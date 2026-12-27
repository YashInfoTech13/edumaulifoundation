# EduMauli Foundation website

Live website: https://edumauli.yashinfotechpune.in/ (the old GitHub address opens it too)

Needs: hosting with PHP 8.1 or newer, MySQL and HTTPS (SSL). Ordinary shared hosting is enough.

If you already uploaded the first version: replace every file except `app/config.php` and the `app/data` folder.

## Put it online
From GitHub: first copy `app/config.sample.php` to `app/config.php` on your hosting. Never put `app/config.php` on GitHub, because this repository is public.

1. In your hosting panel, create a MySQL database and a user for it.
2. Open `app/config.php`. Enter the website address, the database details, and a private SETUP_CODE of 10 or more characters.
3. Upload everything in this folder to `public_html`. Include the hidden `.htaccess` files.
4. Open `https://your-site/admin/`. Enter the setup code and create your admin login.
5. In Settings, enter your UPI ID and bank account, your Razorpay keys, or both. Save.
6. If a red warning about the "app" folder appears, stop and ask your host to block that folder.
7. Make one small real donation yourself. Check the receipt, the admin panel and the email.

## Take payments without PHP hosting
On GitHub Pages, open `pay-details.js`, type the foundation's UPI ID and bank details, and save. Donors then pay by UPI or bank transfer and send the details by WhatsApp or email. Check your bank before you send a receipt. On PHP hosting, enter the details in the admin panel instead; this file is then ignored.

## Razorpay
1. Open an account in the foundation's name and finish its KYC. Start with test keys, then change to live keys.
2. In Razorpay, set payment capture to automatic.
3. Add a webhook: `https://your-site/api/?a=webhook`. Events: payment.captured, payment.failed, order.paid, refund.processed. Put the same webhook secret in Settings.
4. Refunds are made in the Razorpay dashboard. They then appear here by themselves.

## Receipts by email
Press Received on a donation and the donor gets the receipt by email. In Settings, enter the foundation's mailbox address and its password so that emails reach the inbox, then press "Send me a test email". "Email again" on the Donations page sends a receipt once more.

## Tax and charity rules
- 80G is OFF at first. In Settings, tick the 80G box only after your CA confirms that the approval is in force. Then donors can ask for certificates and receipts show the 80G number.
- In Razorpay, keep international payments switched off. The foundation must not take foreign donations without FCRA registration or prior permission.
- The admin panel has a "Legal duties" page with dates. Go through it with your CA.
- Give each admin their own login. Remove people who leave. Payment detail changes need a password and are emailed to every admin.

## Every week
- Donations: check each "To check" payment against your bank, then press Received.
- Offers of help: contact people and update their status.
- Spending: record what the money paid for.
- News: add a short update. It appears at the top of the home page.
- Take a backup of the database AND of `app/data/key.php`. Without that key file, saved PAN numbers cannot be read. When you upload a new version, never overwrite or delete `app/data`.

## Please note
- The receipt is not the income-tax certificate. Download the donations for your CA, who files Form 113 and issues Form 114 by 31 May.
- Emails are sent from edumauli@yashinfotechpune.in, an alias of info@yashinfotechpune.in. Change it in Settings, under Mailbox for receipts.
- Text on the Policies page is a draft for the foundation to approve.
