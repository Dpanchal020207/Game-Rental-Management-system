# ONYXPLAY — Game Rental Management System

A full-stack web-based **Game Rental Management System** built with **PHP 8.2**, **MariaDB / MySQL**, **HTML/CSS/JavaScript**, **Razorpay** checkout, and **PHPMailer** for email notifications and 2FA OTP verification.

---

## Features

### Storefront & Customer Portal
- **Browse & Discover:** Home page, filterable catalog, and gadget detail pages with multi-image galleries.
- **Supported Categories:** Games, Consoles, Accessories, Digital Accounts, Subscriptions, VR Headsets, Controllers, and Racing Wheels.
- **Cart & Rental Booking:** Add items to cart, choose delivery and return dates, calculate daily rental totals, and place orders.
- **Payments:** Integrated Razorpay checkout flow (`payment.php`).
- **Booking Management:** View booking history and status updates (`Pending`, `Confirmed`, `Dispatched`, `Delivered`, `Returned`, `Cancelled`) and cancel eligible orders.
- **Account & Security:** Registration, login, forgot password, profile management, and **2FA OTP verification** (`verify_otp.php`, `otp_helper.php`).
- **Responsive UI:** Left-sidebar navigation with mobile drawer and built-in **Light / Dark theme toggle**.
- **Support:** Built-in FAQ page.

### Admin Panel
- **Admin Dashboard:** Centralized overview and order management (`admin_dashboard.php`, `admin_update_order.php`).
- **Gadget Management:** Add, edit, and crop gadget images (`admin_gadgets.php`, `admin_edit_gadget.php`, `crop.php`).
- **Hardware Unit Tracking:** Track individual units by unique serial number and status (`Available`, `Rented`, `Under Maintenance`) via `admin_hardware.php`.
- **User Management:** View and manage customer accounts with soft-delete support (`admin_users.php`).
- **Order Emails:** Automated order confirmation emails and manual resend support (`order_email_helper.php`, `resend_order_email.php`).

---

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| Backend | PHP 8.2 (`mysqli`) |
| Database | MariaDB / MySQL |
| Frontend | HTML5, CSS3, JavaScript (Owl Carousel, SlickNav, Animate.css) |
| Email & OTP | PHPMailer (SMTP) |
| Payments | Razorpay Checkout |
| Local Server | XAMPP |

---

## Project Structure

```text
gamerental/
├── assets/                 # Additional stylesheet assets
├── css/                    # Vendor CSS (animate, owl.carousel, slicknav)
├── img/                    # Logos, favicon, and UI images
├── includes/               # Shared header and footer includes
├── js/                     # Frontend JavaScript and vendor plugins
├── PHPMailer/              # PHPMailer library for SMTP emails
├── uploads/                # Uploaded gadget and gallery images
├── db.php                  # Database connection, session & helper functions
├── schema.sql              # Database schema and seed data
├── index.php               # Storefront landing page
├── catalog.php             # Full product catalog
├── gadget_details.php      # Single gadget view with gallery
├── cart.php / cart_action.php
├── checkout.php / payment.php
├── login.php / register.php / logout.php / verify_otp.php / forgot_password.php
├── customer_dashboard.php / profile.php / cancel_order.php / faq.php
├── admin_dashboard.php / admin_gadgets.php / admin_edit_gadget.php
├── admin_hardware.php / admin_users.php / admin_update_order.php / crop.php
├── otp_helper.php / order_email_helper.php / resend_order_email.php
├── style.css / endgame_style.css
├── Game_Rental_Management_System_Presentation_Updated.pptx
├── Game_Rental_Management_System_SRS_Updated.docx
├── .gitignore
├── .htaccess
├── LICENSE
└── README.md
```

---

## Database Schema

Importing [`schema.sql`](schema.sql) creates the following tables:
- `users` — Customers and admins, OTP fields, verification flag, soft-delete columns, and activity tracking
- `categories` — Rental item categories (seeded automatically)
- `gadgets` — Rental listings with daily pricing and category references
- `gadget_images` — Additional gallery images per gadget
- `hardware_units` — Individual serialized units and availability statuses
- `bookings` — Rental orders, date ranges, delivery details, totals, and statuses
- `booking_items` — Line items linking bookings to specific hardware units

---

## Local Setup (XAMPP)

### 1. Clone the repository
Place the project inside your XAMPP `htdocs` folder:

```bash
cd C:\xampp\htdocs
git clone https://github.com/Dpanchal020207/Game-Rental-Management-system.git gamerental
```

### 2. Import the database
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Create a new database named `gamerental`.
4. Import `schema.sql` into the `gamerental` database.

> **Note:** [`db.php`](db.php) is configured for MySQL port `3307` (`root` with empty password). If your XAMPP MySQL runs on the default port `3306`, update `$port` in `db.php`.

### 3. Create local configuration files
Sensitive configuration files are excluded from this repository via [`.gitignore`](.gitignore). Before using email OTP, order emails, SMS, or Razorpay checkout, create these files locally in the project root with your own credentials:

- `smtp_config.php` — SMTP host, port, username, password, and sender settings (required by `otp_helper.php` and `order_email_helper.php`)
- `sms_config.php` — SMS gateway configuration (required by `otp_helper.php`)
- `razorpay_config.php` — Razorpay API constants including `RAZORPAY_KEY_ID` (required by `payment.php`)

### 4. Run the application
Open your browser and visit:

```text
http://localhost/gamerental
```

---

## Default Admin Account

The seed data in `schema.sql` creates a default admin account for local testing:
- **Email:** `admin@admin.com`
- **Password:** `password`

> **Security Note:** Change the default admin password immediately and use hashed passwords before deploying to any public or production environment.

---

## Project Documentation

- **SRS Document:** `Game_Rental_Management_System_SRS_Updated.docx`
- **Presentation:** `Game_Rental_Management_System_Presentation_Updated.pptx`

---

## Security & Ignored Files

The repository's [`.gitignore`](.gitignore) excludes local credentials and runtime files so they are never committed:
- `credentials.txt`, `smtp_config.php`, `razorpay_config.php`, `sms_config.php`
- `otp_log.txt`, `order_email_log.txt`, `*.log`
- `uploads/*.csv`
- `nbproject/`, `.vscode/`, `.idea/`

---

## License

This project is licensed under the terms of the [LICENSE](LICENSE) file in this repository.
