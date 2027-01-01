# 🔐 PHP Auth Master

A ready-to-use **login / sign-up / session system** in plain PHP and MySQL, with two roles (**admin** and **user**), a remember-me cookie, a page that lists every signed-in device, and an AdminLTE admin panel for managing users. No framework and no Composer: drop the folder on any PHP + MySQL host and it runs.

![Admin panel: user settings](./screenshots/desktop-admin-users.webp)

## 📑 Table of Contents

- [Features](#-features)
- [Screenshots](#-screenshots)
- [Getting Started](#-getting-started)
- [How It Works](#%EF%B8%8F-how-it-works)
- [Security](#%EF%B8%8F-security)
- [Project Structure](#-project-structure)
- [Tech Stack](#-tech-stack)
- [Contributing](#-contributing)
- [License](#-license)
- [Connect with Me](#-connect-with-me)

## ✨ Features

- 📝 **Sign up** with first/last name, email, username and password; the email and username are checked live (`signup/check_availability.php`) before you submit.
- 🔑 **Login** by username + password over AJAX, with SweetAlert2 messages.
- 🍪 **Remember me for 30 days**: a `session_token` cookie brings you back in after the PHP session expires, as long as that device is still in the active-sessions list.
- 🖥️ **Active sessions**: every login stores the device (OS + version from the User-Agent), the IP and the last activity time. You can rename your current device and sign out any device remotely.
- 👤 **Profile**: edit your name, change your password (this signs out your other devices) and upload a profile picture.
- 🧑‍💼 **Admin panel** (`/admin/`): a searchable, paginated users table (DataTables), an **Add User** form with a role picker, and a details page per user to edit, reset the password, change the picture or delete the account.
- 🎭 **Role-based redirects**: the `ROLES` map in `config.php` sends each role to its own home (`admin` → `/admin/`, `user` → `/`); every page calls `check_session('<role>')`.
- 🧱 **Tiny data layer**: a `Database` class wraps PDO with `select`, `insert`, `update`, `delete` and `count`, all using prepared statements.

> ℹ️ The four coloured cards on both dashboards (150 orders, 53 % bounce rate, …) are static AdminLTE placeholders, and the navbar search, messages and notification icons are not wired up. They are there to be replaced by your own app.

## 📸 Screenshots

All screenshots were taken in headless Chrome from a local run of this code with the seeded demo data.

| 🔑 Login | 📝 Sign up |
| :---: | :---: |
| ![Login](./screenshots/desktop-login.webp) | ![Sign up](./screenshots/desktop-signup.webp) |
| 🧑‍💼 **Admin dashboard** | 🔎 **Admin: user details** |
| ![Admin dashboard](./screenshots/desktop-admin-dashboard.webp) | ![User details](./screenshots/desktop-admin-user-details.webp) |
| 👤 **User profile** | 🖥️ **Active sessions** |
| ![Profile](./screenshots/desktop-user-profile.webp) | ![Active sessions](./screenshots/desktop-user-sessions.webp) |

### 📱 Mobile (390 px)

| Login | Sign up | Users | Profile | Sessions |
| :---: | :---: | :---: | :---: | :---: |
| <img src="./screenshots/mobile-login.webp" alt="Mobile: login" width="160"> | <img src="./screenshots/mobile-signup.webp" alt="Mobile: sign up" width="160"> | <img src="./screenshots/mobile-admin-users.webp" alt="Mobile: admin users" width="160"> | <img src="./screenshots/mobile-user-profile.webp" alt="Mobile: profile" width="160"> | <img src="./screenshots/mobile-admin-sessions.webp" alt="Mobile: active sessions" width="160"> |

## 🚀 Getting Started

### ✅ Requirements

- PHP 7.4 or newer with the `pdo_mysql` and `fileinfo` extensions
- MySQL 5.7+ or MariaDB 10.3+
- The project must be served from the **web root** of a host (pages link to `/login/`, `/admin/`, …)

### 1️⃣ Clone the repository

```bash
git clone https://github.com/Iqbolshoh/php-auth-master.git
cd php-auth-master
```

### 2️⃣ Create the database

```bash
mysql -u root -p < database.sql
```

This creates `auth_master_db` with the `users`, `active_sessions` and `failed_attempts` tables and two demo accounts.

### 3️⃣ Configure the connection

`config.php` reads the connection from environment variables and falls back to a local XAMPP/MAMP setup:

| Variable | Default |
| --- | --- |
| `DB_SERVER` | `localhost` |
| `DB_USERNAME` | `root` |
| `DB_PASSWORD` | *(empty)* |
| `DB_NAME` | `auth_master_db` |

Set them in your web server / PHP-FPM pool, or edit the defaults in `config.php`. The time zone is set there too (`Etc/GMT-5`, i.e. UTC+5); MySQL timestamps follow it automatically.

### 4️⃣ Run it

```bash
php -S localhost:8000
```

Open <http://localhost:8000/login/>. Apache or nginx work the same way, as long as the folder is the document root and PHP can write to `src/images/profile_picture/`.

### 🔑 Demo accounts

| Role | Username | Password |
| --- | --- | --- |
| Admin | `iqbolshoh` | `IQBOLSHOH` |
| User | `user` | `IQBOLSHOH` |

⚠️ These are demo defaults from `database.sql`. Change both passwords (Profile → Edit Profile) or delete the rows before putting the app online.

## ⚙️ How It Works

1. **Login / sign up** (`login/index.php`, `signup/index.php`) validate the form, then `Database::start_user_session()` regenerates the session id, stores the user in `$_SESSION`, sets the `session_token` cookie (HttpOnly, SameSite=Strict, Secure on HTTPS) and adds a row to `active_sessions`.
2. **Every protected page** calls `check_session('admin')` or `check_session('user')`. The visitor must be logged in with that role **and** their session id must still be in `active_sessions`; otherwise they go to `/login/` or `/logout/`.
3. **Remember me** (`login/check_cookie.php`): when the PHP session is gone, the `session_token` cookie is looked up in `active_sessions`. Only a matching row logs the browser back in, and the user is loaded from that row. Unknown or revoked tokens are cleared.
4. **Signing out a device** deletes its `active_sessions` row, so that device is logged out on its next request and its cookie stops working.
5. **Logout** (`/logout/`) deletes the row, destroys the session and expires the cookie.

### ➕ Adding a role

1. Add it to the `role` `ENUM` in the `users` table.
2. Add it to `ROLES` in `config.php` with its home path, e.g. `'manager' => '/manager/'`.
3. Create that folder and start each page with `$query->check_session('manager');`.

The admin **Add User** form lists every key of `ROLES`, and the server refuses any other value.

## 🛡️ Security

- 🔒 Passwords hashed with `password_hash()` / checked with `password_verify()`.
- 🧾 All queries use PDO prepared statements.
- 🎫 CSRF token on every form and AJAX request, compared with `hash_equals()`.
- ⏳ Brute-force lockout: 5 wrong passwords from one IP lock login for 15 minutes.
- 🔄 Session id regenerated at login and sign-up (no session fixation).
- 🍪 The remember-me cookie is trusted only through its `active_sessions` row; any device can be revoked.
- 🖼️ Profile pictures must be real JPG, PNG, GIF or WebP images up to 2 MB; the stored file gets a random name and an extension taken from the detected type.
- 🧯 Database errors are written to the PHP error log; visitors only see a generic message.
- ✂️ Output is escaped with `htmlspecialchars()`, and the Host header is reduced to safe characters before use.

## 🗂 Project Structure

```
php-auth-master/
├── config.php              # DB settings, ROLES, Database class, session/cookie/upload helpers
├── database.sql            # Schema + two demo accounts
├── index.php               # User dashboard (placeholder cards)
├── profile.php             # User profile + edit modal
├── active_sessions.php     # User's signed-in devices
├── header.php / footer.php # User panel layout (AdminLTE sidebar, logout dialog)
├── admin/
│   ├── index.php           # Admin dashboard (placeholder cards)
│   ├── users.php           # Users table, Add User form, user details/edit/delete
│   ├── profile.php         # Admin's own profile
│   ├── active_sessions.php # Admin's signed-in devices
│   └── header.php / footer.php
├── login/
│   ├── index.php           # Login form + lockout
│   └── check_cookie.php    # Already-logged-in redirect + remember-me restore
├── signup/
│   ├── index.php           # Registration form
│   └── check_availability.php # Live email/username check
├── logout/index.php
├── src/images/             # Logo + profile_picture/ uploads
├── screenshots/            # Images used in this README
├── favicon.ico
└── LICENSE
```

## 🛠 Tech Stack

![PHP](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-7952B3?style=for-the-badge&logo=bootstrap&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)
![jQuery](https://img.shields.io/badge/jQuery-0769AD?style=for-the-badge&logo=jquery&logoColor=white)

- 🐘 **PHP** (no framework) with **PDO** for MySQL
- 🎨 **Bootstrap 5** + **AdminLTE 3** for the panels, **Font Awesome** icons
- 💬 **SweetAlert2** for dialogs, **DataTables** for the admin users table
- All front-end libraries load from public CDNs, so there is nothing to build or install.

## 🤝 Contributing

Contributions are welcome! Some ideas:

- 📧 email verification and "forgot password" links;
- 📊 real numbers on the dashboard cards;
- 🔎 making the navbar search work;
- 🧪 an automated test suite.

1. Fork the repository.
2. Create a branch: `git checkout -b feature/my-idea`.
3. Commit your changes: `git commit -m "Add my idea"`.
4. Push the branch and open a pull request.

## 📄 License

This project is open source under the [MIT License](./LICENSE).

## 📬 Connect with Me

💬 I love meeting new people and talking about tech, business and creative ideas. You can reach me on any of these platforms:

<div align="center">

[![Website](https://img.shields.io/badge/Website-4285F4?style=for-the-badge&logo=googlechrome&logoColor=white)](https://iqbolshoh.uz)
[![GitHub](https://img.shields.io/badge/GitHub-181717?style=for-the-badge&logo=github&logoColor=white)](https://github.com/iqbolshoh)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-0A66C2?style=for-the-badge&logo=linkedin&logoColor=white)](https://linkedin.com/in/iqbolshoh)
[![Telegram](https://img.shields.io/badge/Telegram-26A5E4?style=for-the-badge&logo=telegram&logoColor=white)](https://t.me/+998997799333)
[![WhatsApp](https://img.shields.io/badge/WhatsApp-25D366?style=for-the-badge&logo=whatsapp&logoColor=white)](https://wa.me/998997799333)
[![Instagram](https://img.shields.io/badge/Instagram-E4405F?style=for-the-badge&logo=instagram&logoColor=white)](https://instagram.com/iqbolshoh.dev)
[![X](https://img.shields.io/badge/X-000000?style=for-the-badge&logo=x&logoColor=white)](https://x.com/iqbolshoh_dev)
[![YouTube](https://img.shields.io/badge/YouTube-FF0000?style=for-the-badge&logo=youtube&logoColor=white)](https://www.youtube.com/@iqbolshoh_dev)
[![Gmail](https://img.shields.io/badge/Gmail-EA4335?style=for-the-badge&logo=gmail&logoColor=white)](mailto:iilhomjonov777@gmail.com)

</div>
