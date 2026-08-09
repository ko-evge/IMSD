# How to run IMS on your computer

Part of the [Olevsoft](https://olevsoft.com) toolset — try the hosted
version with no install at [demo.olevsoft.com](https://demo.olevsoft.com)
(login `admin` / `USR`). Source of the report engine and UI components
IMS2 is built on: [PForm2](https://github.com/ko-evge/PForm2),
[UIKit](https://github.com/ko-evge/uikit).

IMS in this folder is the desktop edition: the database lives in a single
file (`data/ims.sqlite`) right inside the folder — no separate MySQL/DB
server to install or configure.

## Computer requirements

- **CPU**: class matters more than age — an Intel Core i5/i7 tier (or AMD
  equivalent), desktop or laptop, any generation. Low-power/budget CPUs
  (Celeron, Atom, Pentium Silver, etc.) will be noticeably slower even if
  bought recently. The app runs in the browser with no build step — the
  CPU has to parse the interface code on the fly, so single-core
  performance matters more than release year.
- **RAM**: 4 GB free minimum, 8 GB is better.
- **Disk**: SSD strongly recommended — on an HDD, and especially inside a
  synced/cloud folder (OneDrive, Google Drive, Dropbox), the app is
  noticeably slower due to the large number of individual files.
  **Do not place the `IMSD` folder inside a synced folder.**
- **Browser**: a current Chrome/Edge/Firefox (latest or previous version).
  Older browsers without ES6 module support won't run the app at all.
- If it still feels slow after everything in this file (see "Important"
  below) — that's most likely a limitation of the specific machine, not
  an app setting. See the detailed breakdown in
  `docs/en/business-logic/performance_en.md`.

## 1. Check your computer (and auto-fix what can be auto-fixed)

**Windows** — double-click `check_setup.bat`.
**macOS / Linux** — from a terminal, inside the IMSD folder: `./check_setup.sh`.

The script looks for PHP (both in standard locations and wherever
XAMPP/WAMP installs it), checks the `pdo_sqlite` extension (the database
won't work without it) and enables it itself if it finds `php.ini`. On
Linux/macOS, if PHP isn't installed at all, the script will ask
permission and install it.

If the script ends with "All set" — go to step 3.

## 2. If PHP isn't found (Windows only)

`check_setup.bat` will detect this and offer to open the download page.
The easiest path is **XAMPP** (it already includes PHP, nothing extra to
configure):

1. https://www.apachefriends.org/download.html — download the Windows installer.
2. Run it, click "Next" through to "Finish." You can uncheck the
   Apache/MySQL components — IMSD only needs PHP.
3. Run `check_setup.bat` again — it will find `php.exe` inside
   `C:\xampp\php\` on its own and remember the path; nothing to type
   manually (no need to touch PATH).

**macOS:**
```bash
brew install php
```
(the `pdo_sqlite` extension is already enabled).

**Linux** — `check_setup.sh` does this itself, no manual steps:
```bash
# Ubuntu/Debian
sudo apt-get install php-cli php-sqlite3 php-mbstring

# Fedora/RHEL
sudo dnf install php-cli php-pdo php-mbstring
```

## 3. Run it

**Windows** — double-click `start_imsd.bat`.

**macOS / Linux** — from a terminal, inside the IMSD folder:
```bash
./start_imsd.sh
```

## 4. Open in your browser

http://127.0.0.1:8010

(use `127.0.0.1`, not `localhost` — on some Windows machines `localhost`
resolves over IPv6 with a noticeable delay on every request, and a single
page load makes dozens of them; `127.0.0.1` removes that delay).

Login: `admin`
Password: `USR`

## 5. Stop it

In the terminal window running the server — `Ctrl+C`.

## Important

- All data lives in `data/ims.sqlite`. To back up, just copy that one file.
- If your antivirus/firewall asks for permission for `php.exe` — allow it
  (the server only listens on `127.0.0.1`, it's not exposed externally).
- Default port is 8010. If it's taken, change the number in
  `start_imsd.sh`/`start_imsd.bat`/`check_setup.*` and in the browser address.
- **If it's still slow on Windows after all the above** — add the `IMSD`
  folder to your antivirus exclusions (Windows Defender: Settings →
  Update & Security → Windows Security → Virus & threat protection →
  Manage settings → Exclusions → Add a folder). With no build step, each
  page load pulls in dozens of individual PHP/JS files, and real-time
  antivirus scanning of every one of them is the second most common cause
  of slowness after `localhost` (see above).
- For a detailed breakdown of slowness causes and how to check them
  yourself — `docs/en/business-logic/performance_en.md`.
- `php_path.txt` (appears on Windows after the first check) — an internal
  file that remembers where `check_setup.bat` found PHP. Don't delete it,
  but it's also fine if it's missing — `check_setup.bat` will recreate it.

## For advanced users

- If PHP is already installed and on PATH (`php -v` works in a console) —
  `check_setup` will find it and won't change anything on the machine
  except creating `php_path.txt` with the path it found.
- To use a specific PHP build of your own (multiple versions on the
  machine, a custom stack, etc.) — write the full path to the desired
  `php.exe`/`php` as a single line in `php_path.txt` next to
  `start_imsd.bat`, before running `check_setup` for the first time. The
  script respects an already-set path and won't override it with
  auto-detection.
- Editing `php.ini` (to enable `pdo_sqlite`) is **always asked for
  separately** before the script changes anything — it's a shared PHP
  config file, and the edit affects every program using that same PHP
  install, not just IMSD. You can decline and enable the extension
  manually.
- On Linux/macOS, `check_setup.sh` installs and changes nothing if `php`
  is already found on `PATH` — installation (`apt-get`/`brew`) is only
  offered when PHP isn't found at all, and only with confirmation.
