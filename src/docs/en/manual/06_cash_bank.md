# Cash/Bank

A document recording money movement: paying a supplier, receiving from a
customer, transferring between your own accounts, paying for services,
etc. Doesn't move goods — money only. Can exist on its own (entered
manually by the user) or be created automatically as a "twin" when a
Receiving, Expenditure/Sale or Point of Sale document is processed with
an account specified (in which case payment is recorded right along with
the goods document, with no separate step).

An automatic twin gets its own number starting with `G-` (for example
`G-1a2b3c4d`) and the date of the goods document; the goods document's
own number is shown on its line as the linked document. A twin can't be
rolled back on its own — it's reversed together with its goods document
(see [Rollback](16_tools_document_fixes.md)).

## Header

Number, date, the account/cash register the document belongs to, the
linked goods document (number/date), comment. As with other documents, the
date cannot fall within a closed accounting period.

## Lines

Each line is a separate transaction:

- **Description** — the purpose of the payment.
- **Debit / Credit** — money leaving or money arriving. A line usually
  fills in only one of the two amounts; both at once is the rare case of a
  compound entry (e.g. conversion/a fee).
- **Destination account** — for a transfer between your own accounts: one
  account is FROM, the other is TO.
- **Counterparty** — an individual or a company the transaction is tied to.
- **Linked document** — the number and date of the document this line pays
  for (e.g. a receipt's number).
- **Order/project**, if the payment relates to a specific order.
- **Operation reason** — an optional field: sale, purchase, service
  payment, etc. Not a separate document type, just a classifier for the
  line (see Service below).

## Logic

During processing, for each open line:

1. The line is tied to the document (number, date, account, order), if
   the link to the underlying document isn't already set — the current
   document's number/date is used.
2. The line is marked processed.
3. If a company counterparty is specified — its balance is updated: the
   difference between debit and credit is added to the balance. A payment
   to a supplier (debit) reduces what's owed to them; a receipt from a
   customer (credit) increases what they owe us (or reduces what we owe
   them, depending on the sign).

Once every line is processed, the document is marked processed. A cash
document by itself doesn't move goods or recalculate stock — it's a
purely money-related operation.

### Service — retired as a separate type

The original system had a separate "service" document — a form for paying
for services with its own extra sums and a two-sided invoice. In IMS2 this
is deliberately NOT split out as a separate document type: paying for a
service is recorded as an ordinary Cash/Bank line, and its meaning ("this
is a service payment") is set through the "operation reason" field, like
any other transaction classification.

## Buttons

| Button | Action |
|---|---|
| **Processing** | Process — lines are tied to the document, counterparty balances are updated |
| **New [Ins]** | Add a line — accounts, debit/credit amounts, counterparty, reason |
| **Edit [F4]** | Edit a line |
| **Delete [Del]** | Delete a line |
| **Reports** | Print (a cash voucher / bank statement) |
| **Save [F2]** | Save a draft without processing |
| **Close [Esc]** | Close the form |

The status bar shows total Debit, total Credit, and Net (Credit − Debit).

## Differences from the reference implementation

- Cash/Bank documents can now be created not just manually but also
  automatically — as a twin of Receiving, Expenditure/Sale or a Point of
  Sale sale when an account is specified: the system creates a cash
  document with the same date, its own `G-…` number and a payment line on
  its own.
- The money direction on a line is encoded only through the debit/credit
  pair — a separate plus/minus flag, which on other document types shows
  whether goods are added or removed, is not used or read by reports for
  cash lines.
