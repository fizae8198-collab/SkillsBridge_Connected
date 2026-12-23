SKILLSBRIDGE — CONNECTED MVP (HTML + CSS + JAVASCRIPT + PHP + MYSQL)
====================================================================
This ZIP replaces the earlier disconnected frontend demo. The HTML pages are separate in /public, CSS and JS are separate, and forms call PHP endpoints using fetch(). PHP uses PDO prepared statements and MySQL stores the data.

RUN IN XAMPP
1. Extract the SkillsBridge_Connected folder into C:\xampp\htdocs\
2. Start Apache and MySQL.
3. Open http://localhost/phpmyadmin/ and Import database.sql.
4. Check public/config/config.php. This project currently uses database=skillsbridge, host=127.0.0.1, port=3307, username=root and a blank password. Change these to match your MySQL settings.
5. Open http://localhost/SkillsBridge_Connected/public/
6. Register a Client + Freelancer account. Add skills in My Profile. Post a project from Projects. Register a second account with matching skills and apply. The client receives a dashboard notification and can read the freelancer's proposal in Dashboard.

VERCEL DEPLOYMENT
- Set Vercel Root Directory to `public` for the current `skillsbridgeconnected-public` project. That folder has its own Dockerfile and Caddyfile so PHP executes instead of being served as source.
- If the Vercel Root Directory is the repository root instead, use the Dockerfile and Caddyfile in the repository root.
- Add DB_HOST, DB_NAME, DB_USER, DB_PASS and DB_PORT under Project Settings > Environment Variables. Use a hosted MySQL database; 127.0.0.1 is only for local XAMPP.
- Import database.sql into that hosted database for a fresh install, then redeploy. Never put production DB credentials in source files.

DATABASE LOCATION AND VIEWING DATA
- MySQL stores this app's data in the `skillsbridge` database on the server configured in public/config/config.php; it is not stored in a PHP file.
- To view it, open http://localhost/phpmyadmin/, select `skillsbridge` in the left sidebar, then open tables such as users, projects, applications, milestones, wallets, transactions, disputes and platform_ledger. The SQL tab can run read-only queries such as `SELECT * FROM projects;`.
- For an existing database, import database-upgrade.sql once in phpMyAdmin > Import. For a new database, import database.sql instead.

WHAT IS CONNECTED AND IMPLEMENTED IN THIS MVP
- Register/login/logout using PHP sessions and password_hash/password_verify.
- An account registered as "both" supports Client and Freelancer modes; single-role accounts cannot switch into a different role.
- Profile bio, city, country, education, experience level, GitHub/portfolio URLs and skills.
- Client project posting with category, budget, deadline, level and required skills.
- Project browsing/search and basic skill match percentage based on shared skills.
- Beginner-level project restriction to Beginner profiles.
- Apply once per project (database unique constraint), cover message and expected price.
- Client can shortlist/accept/reject applications; acceptance notifies both sides and creates two 50% milestones.
- Dashboard milestone flow: hiring agrees the freelancer's offer (or uses the posted budget), then creates two 50% milestones. Client funds the first stage into escrow, freelancer submits it, client approves/releases it, then the second stage can be funded and released. Project completion follows release of all stages.
- Demo wallet, escrow, transaction history, platform-fee ledger and admin dispute resolution (release/refund/split).
- Rule-based FAQ chatbot is available across the public pages.
- Freelancer services listing and service creation.
- Project status field and review schema are included; review workflow is limited in this MVP.
- DOM Lab demonstrates basic selectors, textContent, events, classList, createElement, appendChild and removeChild.

IMPORTANT SCOPE NOTES
All wallet top-ups and escrow transfers are simulations in the local database. No card/bank gateway, real-money custody, bank withdrawal, or automated payout is connected. The freelancer receives a 90% internal wallet credit after approval; the 10% commission is recorded in platform_ledger for the platform operator. Do not treat demo balances as money or use real customer data before a security review. Direct chat, email verification, password reset, and advanced project moderation are not implemented.

ADMIN SETUP
After registering your account, run this in phpMyAdmin > SQL:
UPDATE users SET role='admin' WHERE email='your-email@example.com';
Then sign in again. Admins can review open disputes from the dashboard.
