<?php
/**
 * DBConnection - Выделенный сервис для управления подключением к БД
 *
 * Паттерн Singleton - одно подключение на приложение
 * Автоматическое переподключение при разрыве соединения
 * Логирование всех операций с БД
 */

class DBConnection {
    private static $instance = null;
    private $connection = null;
    private $config = [];
    private $isConnected = false;

    /**
     * Получить singleton экземпляр
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Приватный конструктор (Singleton)
     */
    private function __construct() {
        $this->loadConfig();
    }

    /**
     * Загрузить конфигурацию БД
     */
    private function loadConfig() {
        $configFile = __DIR__ . '/../config/database.php';

        if (!file_exists($configFile)) {
            throw new Exception("Database config not found: $configFile");
        }

        $this->config = require $configFile;
    }

    /**
     * Подключиться к БД
     */
    public function connect() {
        if ($this->isConnected) {
            return $this->connection;
        }

        try {
            $driver = $this->config['driver'] ?? 'mysql';

            if ($driver === 'sqlite') {
                $dsn = 'sqlite:' . $this->config['path'];
                $this->connection = new PDO($dsn, null, null, $this->config['options']);
            } else {
                $dsn = sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                    $this->config['host'],
                    $this->config['port'],
                    $this->config['database'],
                    $this->config['charset']
                );

                $this->connection = new PDO(
                    $dsn,
                    $this->config['username'],
                    $this->config['password'],
                    $this->config['options']
                );
            }

            $this->isConnected = true;
            $this->log('✓ Database connected: ' . $this->config['database']);

            return $this->connection;

        } catch (PDOException $e) {
            $this->log('✗ Connection failed: ' . $e->getMessage(), 'error');
            throw new Exception('Database connection failed: ' . $e->getMessage());
        }
    }

    /**
     * Отключиться от БД
     */
    public function disconnect() {
        $this->connection = null;
        $this->isConnected = false;
        $this->log('Database disconnected');
    }

    /**
     * Получить текущее подключение
     */
    public function getConnection() {
        if (!$this->isConnected) {
            $this->connect();
        }
        return $this->connection;
    }

    /**
     * Проверить живое ли подключение
     */
    public function isAlive() {
        if (!$this->isConnected) {
            return false;
        }

        try {
            $this->connection->query('SELECT 1');
            return true;
        } catch (Exception $e) {
            $this->isConnected = false;
            $this->log('Connection lost: ' . $e->getMessage(), 'warning');
            return false;
        }
    }

    /**
     * Переподключиться при разрыве соединения
     */
    public function reconnectIfNeeded() {
        if (!$this->isAlive()) {
            $this->disconnect();
            return $this->connect();
        }
        return $this->connection;
    }

    /**
     * Выполнить SELECT запрос
     */
    public function query($sql, $params = []) {
        try {
            $this->reconnectIfNeeded();
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (Exception $e) {
            $this->log("Query error: " . $e->getMessage(), 'error');
            throw $e;
        }
    }

    /**
     * Выполнить SELECT запрос (один результат)
     */
    public function queryOne($sql, $params = []) {
        try {
            $this->reconnectIfNeeded();
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetch();
        } catch (Exception $e) {
            $this->log("Query error: " . $e->getMessage(), 'error');
            throw $e;
        }
    }

    /**
     * Выполнить INSERT/UPDATE/DELETE
     */
    public function execute($sql, $params = []) {
        try {
            $this->reconnectIfNeeded();
            $stmt = $this->connection->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        } catch (Exception $e) {
            $this->log("Execute error: " . $e->getMessage(), 'error');
            throw $e;
        }
    }

    /**
     * Получить последний вставленный ID
     */
    public function lastInsertId() {
        return $this->connection->lastInsertId();
    }

    /**
     * Начать транзакцию
     */
    public function beginTransaction() {
        $this->reconnectIfNeeded();
        $this->connection->beginTransaction();
        $this->log('Transaction started');
    }

    /**
     * Завершить транзакцию
     */
    public function commit() {
        $this->connection->commit();
        $this->log('Transaction committed');
    }

    /**
     * Откатить транзакцию
     */
    public function rollback() {
        $this->connection->rollBack();
        $this->log('Transaction rolled back');
    }

    /**
     * Получить информацию о подключении
     */
    public function getInfo() {
        $driver = $this->config['driver'] ?? 'mysql';
        // label — то, что реально отличает один экземпляр БД от другого для
        // человека: для SQLite это имя файла (database всегда 'ims' по
        // умолчанию и ничего не говорит), для MySQL — имя БД.
        $label = $driver === 'sqlite'
            ? basename((string)($this->config['path'] ?? ''))
            : ($this->config['database'] ?? '');
        return [
            'driver'    => $driver,
            'host'      => $this->config['host'],
            'database'  => $this->config['database'],
            'label'     => $label,
            'connected' => $this->isConnected,
            'alive'     => $this->isAlive()
        ];
    }

    /**
     * Логирование операций
     */
    private function log($message, $level = 'info') {
        // 'info' (connect/disconnect/transaction start-commit-rollback — штатная
        // работа на КАЖДЫЙ запрос) не пишем — аудит 2026-07-23 нашёл лог в 27 МБ,
        // почти целиком состоящий из "✓ Database connected" по несколько раз на
        // запрос. error/warning — реальные проблемы, их оставляем.
        if ($level === 'info') return;

        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] $message";
        error_log($logMessage);
    }

    /**
     * Запретить клонирование
     */
    private function __clone() {}

    /**
     * Запретить десериализацию
     */
    public function __wakeup() {}
}

?>
