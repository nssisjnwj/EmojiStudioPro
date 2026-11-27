# Madeline-Termux

ابزار محلی Termux برای نصب MadelineProto، بررسی محیط و ورود تعاملی به حساب تلگرام با ذخیره نشست فقط روی گوشی.

## نصب روی Android / Termux

1. Termux را از منبع معتبر نصب و باز کنید.
2. مخزن را دریافت کنید:
   ```sh
   pkg update && pkg upgrade
   pkg install git
   git clone https://github.com/nssisjnwj/EmojiStudioPro.git
   cd EmojiStudioPro/Madeline-Termux
   chmod +x install.sh login.sh
   ./install.sh
   ```
3. بررسی محیط:
   ```sh
   php checker.php
   ```

## ورود و ساخت Session محلی

اجرا کنید:
```sh
./login.sh
```

ترتیب کار:
1. API ID
2. API Hash
3. شماره تلفن (در prompt خود MadelineProto)
4. کد ورود تلگرام
5. رمز دومرحله‌ای، اگر حساب فعال کرده باشد

پس از تأیید ورود، فایل نشست در مسیر زیر داخل فضای خصوصی Termux ساخته می‌شود:

```
Madeline-Termux/session/telegram.madeline
```

این فایل از قبل روی حافظه گوشی است؛ نیازی به دانلود از GitHub یا انتقال به پوشه عمومی گوشی ندارد.

## امنیت

- پوشه `session` در Git نادیده گرفته شده و فایل‌های نشست نباید commit یا upload شوند.
- نشست در حافظه خصوصی Termux نگهداری می‌شود و اسکریپت آن را به Downloads، وب‌سایت یا سرور دیگری کپی نمی‌کند.
- دسترسی پوشه با مجوز `0700` و فایل نشست با `0600` محدود می‌شود.
- API Hash، کد ورود و رمز دومرحله‌ای را برای هیچ‌کس ارسال نکنید.
- اگر نشست افشا شد، از Telegram > Settings > Devices نشست ناشناس را خاتمه دهید.
- ورود فقط برای حساب خودتان انجام شود. این ابزار محتوای فایل نشست را چاپ یا آپلود نمی‌کند.
