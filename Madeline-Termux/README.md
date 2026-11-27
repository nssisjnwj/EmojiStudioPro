# Madeline-Termux

ابزار آماده‌سازی محیط Termux و بررسی اولیه فایل‌های محلی MadelineProto.

> این پوشه ابزار دریافت کد ورود، رمز دومرحله‌ای یا ساخت/انتقال اعتبارنامه ورود نیست. فایل‌های نشست را در GitHub، چت یا فضای عمومی قرار ندهید.

## نصب روی Android / Termux

1. Termux را از منبع معتبر نصب و باز کنید.
2. مخزن را دریافت کنید:
   ```sh
   pkg update && pkg upgrade
   pkg install git
   git clone https://github.com/nssisjnwj/EmojiStudioPro.git
   cd EmojiStudioPro/Madeline-Termux
   chmod +x install.sh
   ./install.sh
   ```
3. بررسی محیط:
   ```sh
   php checker.php
   ```

## وابستگی MadelineProto

اسکریپت نصب PHP و Composer را نصب می‌کند و کتابخانه را در همین پوشه نصب می‌کند. نصب ممکن است به اینترنت و فضای ذخیره‌سازی کافی نیاز داشته باشد.

## امنیت

- فایل‌های نشست، API Hash، کد ورود و رمز دومرحله‌ای را در GitHub کامیت نکنید.
- از پوشه خصوصی و حافظه امن استفاده کنید.
- اگر فایل نشست افشا شد، از بخش Devices تلگرام نشست ناشناس را خاتمه دهید.
- این ابزار فقط پیش‌نیازها و وجود/مجوز فایل محلی را بررسی می‌کند؛ محتوای نشست را نمی‌خواند.
