# Jaya Motor: Car Workshop Service Tracking System (CWSTS)

Group project for **BIE 10103 Software Engineering Principles**, FSKTM, UTHM.
A working web application for the system described in the project report: customers book a service and follow their car through seven repair stages, while advisors, mechanics, the parts manager and the workshop manager each get their own screens.

**Team:** Orwa Idris Osman Nafie (BI240039) and Omer Mohamed Hashim Mohamedkhier (BI240035)

## Technology (as proposed in the report, section 5)

| Tier | What is used |
|---|---|
| Presentation | HTML, CSS and JavaScript (no build step), responsive for phones and tablets |
| Application | PHP 8 REST API (`api/`), session login, role checks, CSRF token |
| Data | MySQL / MariaDB through PDO prepared statements |

Passwords are hashed with `password_hash`. Every request is checked on the server for login, role and ownership, and job rules (for example, repair cannot start until the customer approves the estimate, and stock cannot go below zero) are enforced in the API.

## Run it with XAMPP (Windows)

1. Copy this folder to `C:\xampp\htdocs\car-workshop`.
2. Open the XAMPP Control Panel and start **Apache** and **MySQL**.
3. Copy `config.sample.php` to `config.php`. The defaults match XAMPP (user `root`, empty password).
4. Create the database and sample data. Either open
   `http://localhost/car-workshop/database/install.php` in the browser, or run in the XAMPP shell:
   `php database/install.php`
5. Open **http://localhost/car-workshop/**

To wipe everything and start again: `php database/install.php --reset` (command line only).

Without XAMPP, `php -S localhost:8080` in this folder also works if PHP and MySQL are installed.

## Demo accounts

The installer creates sample users. The password for all of them is `demo1234`.

| Username | Role | What they see |
|---|---|---|
| `aiman` | Customer | Own jobs, estimates to approve, booking, garage, history |
| `farah` | Service advisor | Job board, bookings, walk-ins, estimates, invoices, payments |
| `hafiz` | Mechanic | Assigned jobs, status updates, work and parts logging |
| `siti` | Parts manager | Stock, reorder alerts, deliveries, suppliers, usage |
| `zul` | Workshop manager | Reports, staff approvals, service prices, and everything advisors do |
| `ali` | Mechanic (waiting) | Signed up as staff and is **waiting for approval**; sign in as `zul` and approve to see the flow |

The public pages need no login: the home page and **Track my car** (try job `JC-0147`, plate `JHB 4521`).
All customers, plates and phone numbers are made up.

## How bookings and staff sign-up work

1. **Customer books.** The booking is *Pending* and gets its job card number at once (for example JC-0154). The customer gets a message with the number.
2. **Staff answer it** (Bookings page): **Accept**, **Reject** (with a reason the customer reads), or **Suggest time** (the customer accepts or declines the new time).
3. Every answer sends a message to the customer's Messages page, and customer replies and cancellations send a message to staff.
4. When the car arrives, the advisor presses **Car arrived**. The job card keeps the same number.
5. **Staff sign-up.** Staff choose a role when they sign up. They cannot sign in until the **workshop manager approves** them (Staff page). They get a message when it is decided. The manager role cannot be self-registered. A new job assigned to a mechanic sends the mechanic a message.

## How it maps to the report

| Report | Where |
|---|---|
| FR1 role-based login | `api/routes.php` (`auth/*`, `need()` role checks) |
| FR2 register vehicles | Customer, My garage |
| FR3 book a service, free slots only | Customer, Book a service (`bookings`, `slots`; 3 bays per slot); staff accept, reject or suggest a time |
| FR4 job card on arrival | Advisor, Bookings, Car arrived (or Walk-in) |
| FR5 estimate approved or rejected online | Advisor adds lines and sends; customer approves |
| FR6 assign mechanic | Job dialog, Assign |
| FR7 / FR8 status, work and parts | Mechanic screens |
| FR9 notifications by SMS, email or WhatsApp | Stored in the `notifications` table and shown on screen; sending through a real gateway is the future work in section 7 |
| FR10 track status and service history | Track my car, customer History |
| FR11 stock deduction and low-stock alert | `jobs/{id}/parts` |
| FR12 invoice and payment | Built automatically at *Ready*, paid by the advisor |
| FR13 reports | Manager, Reports |

Database design: `database/schema.sql`.

## Tests

With the server running (`php -S 127.0.0.1:8080` in this folder and a freshly installed sample database):

```
php tests/api_test.php
```

It checks 67 rules end to end, including role access, the three-bay slot limit, estimate approval before repair, stock checks and invoice totals.
