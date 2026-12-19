# Classroom Banking Application

A PHP and MySQL-based classroom banking application that simulates basic banking operations. Customers can create accounts, fund their accounts through Paystack, transfer money to other customers, view transaction history and manage their profiles. Administrators can view and manage customer records.

## Technologies Used

- PHP
- MySQL
- MySQLi
- HTML
- CSS
- Composer
- vlucas/phpdotenv
- Paystack Payment Gateway
- XAMPP

## Features

### Customer Features
- Customer registration and login.
- Secure password hashing and verification.
- Automatic generation of unique 10-digit account numbers.
- Customer dashboard displaying account balance.
- Account funding through Paystack.
- Money transfers between customer accounts.
- Transaction history with All and Last 7 Days filters.
- Profile information management.
- Profile photo uploads with file validation.
- Session-based authentication and automatic session expiry.

### Administrator Features
- Administrator authentication and role protection.
- View registered customers.
- View individual customer details.
- Edit customer names and email addresses.
- Restricted access to administrative pages.

## Project Setup

### 1. Requirements

Install the following:

- XAMPP
- Composer
- A web browser

Ensure Apache and MySQL are running from the XAMPP Control Panel.

### 2. Place the Project in XAMPP

Copy the project folder into your XAMPP `htdocs` directory.

Example:

```text
C:\xamppnew\htdocs\oct-2026\bank-app
```

### 3. Create the Database

1. Open phpMyAdmin:

   `http://localhost/phpmyadmin`

2. Create a database named:

   `classroom_bank`

3. Select the database.
4. Open the Import tab.
5. Import the project's `database.sql` file.

The database contains the tables required for users, accounts and transactions.

### 4. Install Composer Dependencies

Open a terminal in the project root directory and run:

```bash
composer install
```

This installs the dependencies specified in `composer.json`, including `vlucas/phpdotenv` for environment variable management.

### 5. Configure Environment Variables

Create a `.env` file in the project root directory.

Copy the contents of `.env.example` into `.env` and configure the values:

```env
APP_ENV=local

DB_HOST=localhost
DB_USERNAME=root
DB_PASSWORD=
DB_DATABASE=classroom_bank

PAYSTACK_SECRET_KEY=
PAYSTACK_PUBLIC_KEY=
```

For local XAMPP installations, the default MySQL username is commonly `root`, with an empty password unless you configured one.

Add your own Paystack Test Mode public and secret keys.

**Important:** Never commit your actual `.env` file or expose your Paystack secret key.

### 6. Run the Application

Open your browser and visit:

`http://localhost/oct-2026/bank-app/`

You can now register a customer account and log in.

## Creating a Demo Administrator

Public registration automatically assigns the customer role. Administrator privileges must be assigned manually.

To create a demo administrator:

1. Register a new account through the application.
2. Open phpMyAdmin.
3. Select the `classroom_bank` database.
4. Open the SQL tab.
5. Run the following query, replacing the email with the registered administrator's email:

```sql
UPDATE users
SET role = 'admin'
WHERE email = 'admin@example.com'
AND role = 'customer';
```

6. Log out and log in again using the administrator account.

The administrator should now be redirected to the Admin Dashboard.

## Paystack Configuration

The application uses Paystack Test Mode for account funding.

To configure payments:

1. Create or access a Paystack account.
2. Obtain your Test Mode public and secret keys.
3. Add the keys to your `.env` file.
4. Ensure your application can make outgoing HTTPS requests through PHP cURL.

The application initializes payments, redirects customers to Paystack checkout and verifies payment references before crediting customer accounts.

Only verified successful payments are credited. The application also prevents duplicate deposit credits.

Use Paystack's official test payment information:

https://paystack.com/docs/payments/test-payments/

Never use real payment credentials for classroom testing.

## Database and Transaction Handling

The application uses three main database tables:

- `users` — stores customer and administrator information.
- `accounts` — stores customer account numbers and balances.
- `transactions` — records deposits and transfers.

Account balances and transaction amounts are stored in kobo to avoid floating-point monetary calculations.

Database transactions and row locking are used to maintain consistency during money transfers and deposit processing.

## Testing Checklist

The following application tests were carried out:

- [x] Customer registration and input validation.
- [x] Duplicate email and password validation.
- [x] Customer login and logout.
- [x] Session expiry and protected routes.
- [x] Paystack deposit verification.
- [x] Duplicate deposit prevention.
- [x] Deposit amount and payment reference validation.
- [x] Successful customer-to-customer transfers.
- [x] Insufficient balance rejection.
- [x] Self-transfer rejection.
- [x] Unknown account rejection.
- [x] Invalid amount rejection.
- [x] Transaction history and date filtering.
- [x] Full account balance transfer.
- [x] Profile photo upload validation.
- [x] Administrator customer listing.
- [x] Administrator customer viewing and editing.
- [x] Customer access restrictions on administrator pages.

## Screenshots

The project submission includes screenshots demonstrating:

1. Customer dashboard after a successful deposit.
2. Completed transfer in transaction history.
3. Administrator customer list.

## Security Considerations

The application implements:

- Password hashing using PHP password hashing functions.
- Prepared MySQLi statements.
- Session-based authentication.
- Role-based access control.
- CSRF token validation.
- Server-side form validation.
- HTML output escaping.
- Secure profile image validation and randomized filenames.
- Paystack server-side payment verification.
- Duplicate transaction prevention.

## Author

Classroom Banking Application — PHP Level 4 Project.