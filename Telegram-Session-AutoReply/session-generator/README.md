# Termux Session Generator

اسکریپت ورود و ساخت Session از قبل در پوشه `Madeline-Termux/` ریشه مخزن وجود دارد. برای جلوگیری از دو نسخه متفاوت، این پوشه همان ابزار را اجرا می‌کند.

## اجرا در Termux

از ریشه مخزن:

```sh
cd Telegram-Session-AutoReply/session-generator
chmod +x run.sh
./run.sh
```

پس از نصب، منوی `manager.php` باز می‌شود. برای ورود با شماره/کد یا QR، گزینه مناسب را از منو انتخاب کنید.

پس از ورود موفق، برای ساخت فایل پشتیبان رمزگذاری‌شده در Downloads:

```sh
cd ../../Madeline-Termux
termux-setup-storage
php transfer.php
```

فایل خروجی یک JSON رمزگذاری‌شده است، نه Session خام. رمز آن را جداگانه و محرمانه نگه دارید.

## بازیابی روی هاست

از فایل `Madeline-Termux/restore-cpanel.php` استفاده کنید. آن را فقط با PHP CLI اجرا کنید و مقصد را خارج از `public_html` قرار دهید. جزئیات کامل در README همان پوشه نوشته شده است.
