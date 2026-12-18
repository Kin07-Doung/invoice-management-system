# CKB IDMS — User Guide by Role

Short, task-based guide for each job role. Log in to the office app at `/login`; drivers use the
phone app at `/driver`. Menus you don't have access to are hidden. Ask an Admin if a screen is missing.

Statuses you will see everywhere:

- **Invoice:** Uploaded → Scheduled → On trip → Delivered / Partial / Failed → Invoice returned → Paid → Closed
- **Trip:** Planned → Approved → Loading → On road → Completed → Closed
- **Delivery type:** **F** Frozen (freezer truck only) · **C** Chill · **N** Normal

---

## Sales / Admin staff

**Upload today's invoices**
1. **Excel Upload** → choose the `.xlsx` exported from the invoicing system → **Upload**.
2. Wait for the status to change from *Parsing* to *Validated* (a few seconds; large files up to a minute).
3. Check the totals: **OK**, **Error**, **Duplicate**, **Hold**. Use the filter to see bad rows and their messages.
4. Click **Download error rows** to get an Excel of the rows that need fixing.
5. Click **Confirm import**. Only invoices whose rows are **all OK** are imported (one bad
   item blocks that whole invoice, so nothing is left off a delivery); they are split into F/C/N jobs and scheduled automatically.
6. Fix the error rows (or the master data — see below) and upload **all rows of those invoices** again as a new file.

**Common row messages**

| Message | What to do |
|---|---|
| Unknown customer — add customer first | Add the customer in **Master Data → Customers**, then re-upload the row |
| Customer missing zone/address (HOLD) | Open the customer, add a delivery address with a zone |
| This row is correct, but invoice … cannot be imported until row(s) … are fixed | Fix the rows named in the message, then re-upload the whole invoice |
| Duplicate line in this file | The same item, qty and amount appears twice on one invoice. Delete the extra row, or combine them into one row |
| Unknown item | Add the product in **Master Data → Products** (or bulk import) |
| Set product type F/C/N | Edit the product and set Frozen / Chill / Normal |
| Duplicate | The invoice number was already imported — nothing to do |

**Check an invoice:** **Invoices** → search by number or customer → open it to see lines, delivery jobs,
the trip, proof of delivery (photos, signature, receiver, GPS) and the full status history.

---

## Dispatcher

**Plan trips** (runs automatically after each cut-off; you can also run it by hand)
1. **Trip Planning** → pick the date (and lane if needed) → **Run trip planning**. Running it again later the
   same day adds new jobs to the existing planned trips.
2. Review proposed trips: truck, driver, stops and the capacity bar. Jobs without truck space show as
   **Unassigned** (you also get an alert) — add a truck or move jobs.
3. Open a trip in **Trips** to change truck/driver, or move a job or a whole stop to another *planned trip on the
   same day*. The system blocks moves that break the rules (e.g. non-frozen goods on a freezer truck).
4. **Approve trip.** The driver gets the trip on their phone (and a Telegram message if set up).
5. Print the **Trip sheet**, **Pick list** and **Loading list** (last stop loaded first) for the warehouse.

**During the day:** **Delivery Board** shows all jobs by lane and status. **Returns & Exceptions** lists failed and
partial deliveries. Failed jobs are rescheduled automatically to the next delivery day; after 3 failures you and
management are alerted.

---

## Warehouse

1. **Trips** → filter today, status *Approved* → open the trip → print the **Pick list** (grouped by freezer /
   chill / dry storage).
2. When all goods are picked → **Mark picked** (trip becomes *Loading*).
3. Load in the order of the **Loading list** → **Mark loaded**.
4. You receive alerts for temperature returns (melted / warm goods).

---

## Driver (phone app `/driver`)

1. Sign in with your phone number or email and password. Tip: *Add to Home screen* to install the app.
2. **Today's trips** appear after the dispatcher approves them. Pick your trip.
3. For Frozen/Chill trips enter the **temperature at loading**, then tap **Start trip**.
4. At each stop: **Open in Maps** to navigate, **Call** the customer if needed, then **I arrived**.
5. For each invoice choose **Delivered**, **Partial** (enter the quantity returned) or **Failed** (choose a reason).
6. Take **photos**, let the receiver **sign on the screen**, type the **receiver name**, and enter **COD cash**
   (amount and method) if the invoice is cash on delivery → **Complete stop**.
7. **No signal?** Keep working. The app saves the stop on the phone and sends it automatically when the signal is
   back (a banner shows how many actions are waiting). It never records the same stop twice.
8. When all stops are done you see the **trip summary**: stops done/failed, cash collected and the signed
   invoices to return. Hand the cash and invoice copies to accounting.

---

## Accounting

1. **Invoice & Cash Handover** → each completed trip shows **expected cash** (what the driver recorded) and
   invoices returned vs expected.
2. Count the cash, enter the **received amount** → **Confirm**. Any difference is recorded and management is alerted.
   The trip becomes *Closed*.
3. As signed invoice copies come back, click **Record return** next to each invoice (it becomes
   *Invoice returned*). Unreturned invoices trigger an alert at the configured time (default 18:00).

---

## Management

- **Dashboard** — today's jobs by type and status, trips on the road, failed stops, unreturned invoices and cash
  still to reconcile.
- **Reports** — on-time %, returns by product and driver performance for a date range.
- **Alerts** — cash differences, repeated failures and other issues that need attention.

---

## Admin

- **Master Data** — products (single or **bulk import from Excel**), customers and branch addresses (zone,
  receiving hours, map coordinates), zones and route order, trucks (type, capacity, max stops, default driver),
  drivers, holidays.
- **Manage columns** — on Customers, Products and Invoices, an admin can rename, hide and move columns, and add new ones (text, number, date, yes/no or a
  list of choices). They show in the table and the form. A product import or invoice upload fills them when the Excel
  file has a header with the same name.
- **Settings** — cut-off time per delivery type, invoice-return alert time, *Normal goods on Chill trucks*
  switch, default max stops, warehouse location, Excel column mapping, Telegram bot token, and *Login security*:
  how long an office user may be inactive (15 minutes to 8 hours) before they must log in again (not the driver app), and how many wrong
  passwords block a login and for how long. To unblock a user sooner, set a new password in Users & Roles.
- **Users & Roles** — create users and give them a role (Sales, Dispatcher, Warehouse, Driver, Accounting,
  Management, Admin). A driver user must also be linked to a driver record in Master Data. The *Role permissions* tab
  changes what each role can do and shows who changed it. Admin and Driver are fixed.
