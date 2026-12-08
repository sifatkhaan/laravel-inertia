# নিরাপত্তা

বর্ণবিলাসে টাকার লেনদেন, শিল্পীর টাকা পাওয়ার তথ্য আর পরিচয়ের কাগজ থাকে। তাই প্রতিটি ধাপে নিচের নিয়মগুলো মানা হয়। নতুন ফিচার যোগ করার সময় এই তালিকা মিলিয়ে দেখুন।

## যা এখন চালু আছে

### Database
- টাকা পাওয়ার account নম্বর **encrypted** (`APP_KEY` দিয়ে)। শুধু শেষ ৪ সংখ্যা আলাদা রাখা আছে, যাতে স্ক্রিন বা log-এ পুরো নম্বর না লাগে।
- একই account দুই শিল্পী ব্যবহার করছে কিনা ধরতে নম্বরের একটা keyed hash (HMAC) রাখা হয়। এটা থেকে নম্বর বের করা যায় না।
- Model-এ `guarded`: status, মালিক (user_id), commission, review-এর ঘর form থেকে বদলানো যায় না।
- চুক্তি মেনে নেওয়ার প্রমাণ (ঠিক লেখাটা, সময়, IP, browser) আলাদা table-এ থাকে, পরে বদলানো হয় না।
- NID নম্বর আর জন্ম তারিখ **encrypted**; নম্বরের শুধু শেষ ৪ সংখ্যা আর HMAC আলাদা (একই NID দুই account-এ দিলে ধরা পড়ে)।
- টাকার হিসাব `decimal(12,2)`-এ, হিসাব bcmath দিয়ে (float কখনো না)। Registration fee-র টাকা, ছাড়, বকেয়া আর status form থেকে বদলানো যায় না (`guarded = ['*']`), শুধু server-এর হিসাব থেকে আসে।
- Coupon গোনা হয় আবেদন পাঠানোর মুহূর্তে, database lock (`lockForUpdate`) দিয়ে: একসাথে অনেকে একই coupon দিলেও ব্যবহারের সীমা ছাড়ায় না; একই registration-এ দুবার গোনা যায় না (unique index)। পাঠানোর পর fee আর বদলানো যায় না।
- প্রতি রাতে backup (docs/BACKUP.md), NID ফাইলসহ।

### Login ও account
- Password কমপক্ষে ৮ অক্ষর, bcrypt hash।
- Login, register, password reset-এ rate limit। একই account-এ বারবার ভুল password দিলে আটকে যায়।
- Block করা account ঢুকতে পারে না।
- শিল্পী-আবেদনের জন্য ইমেইল নিশ্চিত থাকা লাগে।
- **টাকা পাওয়ার তথ্য বা NID দেখা বা বদলানোর আগে আবার password চাওয়া হয়** (login বা password দেওয়ার পর ১৫ মিনিট পর্যন্ত মনে রাখে)।
- টাকা পাওয়ার তথ্য বদলালে শিল্পীকে ইমেইল যায়। বদলানো account আবার যাচাই না হওয়া পর্যন্ত টাকা পাঠানো যাবে না।

### Route ও code
- প্রতিটি route-এ `auth`, `verified`, role/permission বা মালিকানা যাচাই। অন্যের ছবি বা তথ্য বদলাতে গেলে 403/404।
- Server-এ সব input যাচাই (validation); browser-এর যাচাইয়ের ওপর ভরসা করা হয় না।
- Upload: শুধু jpg/png/webp, সর্বোচ্চ ১০MB, ন্যূনতম মাপ। আসল ছবি private disk-এ।
- NID-এর ছবি: `storage/app/kyc`-এ (web থেকে সরাসরি খোলা যায় না)। Save-এর আগে ছবি নতুন করে বানানো হয় (ফোনের GPS/EXIF তথ্য মুছে যায়), তারপর ফাইলটাই encrypted করে রাখা হয়। শুধু মালিক (পরে যাচাই দল) একটা route দিয়ে দেখতে পারে, `no-store` সহ; পুরনো ছবি বদলালে মুছে ফেলা হয়।
- Test কখনো আসল ফাইলে হাত দেয় না: সব disk test-এ নকল (fake)।
- লেখার (write) route-এ throttle, প্রতিটি route-এর আলাদা গণনা (`throttle:10,1,payout`)। আগে সব route এক গণনায় ছিল, তাই ছবি upload-এর পর অন্য ধাপ আটকে যেতে পারত।
- Coupon কোড অনুমান ঠেকাতে মিনিটে ৬ বার চেষ্টা; ভুল, বন্ধ বা অন্যের জন্য রাখা কোড, সবগুলোতেই একই বার্তা (কোন কোড আছে তা বোঝা যায় না)।
- শিল্পী যাচাইয়ের পাতা শুধু `manage artists` অনুমতি থাকা admin দেখে (moderator নয়), আর খোলার আগে আবার password চায়। সেখানেও account আর NID নম্বরের শুধু শেষ ৪ সংখ্যা; NID-এর ছবি প্রতিবার খুললে কে, কখন, কোন IP থেকে, security log-এ লেখা থাকে।
- অনুমোদন/ফেরত/স্থগিত database lock দিয়ে হয়, আর শুধু নিয়মমতো অবস্থা থেকে (যেমন শুধু পাঠানো আবেদনই অনুমোদন করা যায়); দুই admin একসাথে দুরকম সিদ্ধান্ত নিতে পারেন না। Commission কখনো ন্যূনতম হারের নিচে নয়; ফি কখনো বকেয়ার বেশি চাওয়া যায় না। স্থগিত শিল্পীর শিল্পী-অধিকার (role) সাথে সাথে চলে যায়।
- শিল্পী dashboard (`/artist`) প্রতিটি request-এ নতুন করে দেখে: অবস্থা "অনুমোদিত" আর শিল্পী role দুটোই লাগে, তাই স্থগিত করার সাথে সাথে ঢোকা বন্ধ। Dashboard-এ টাকা পাওয়ার তথ্যের শুধু শেষ ৪ সংখ্যা; সেখান থেকে কিছু বদলানো যায় না।
- Public শিল্পী পাতা (`/artists/{slug}`) শুধু অনুমোদিত শিল্পীর; বাকি সবার জন্য একই 404 (আবেদন আছে কিনা বোঝা যায় না)। ইমেইল, ফোন, টাকা, NID, website বা social link কিছুই সেখানে যায় না (ক্রেতা শুধু platform-এর মাধ্যমে যোগাযোগ করবেন; লিংক শুধু admin দেখেন)। স্থগিত শিল্পীর শিল্পকর্ম দোকান থেকেও সরে যায়।
- Commission-এর নিয়ম (সর্বনিম্ন/সাধারণ হার, দামি কাজে কম হারের ধাপ, প্রতি শিল্পকর্মে সর্বোচ্চ, বাইরে লেনদেন নিষেধের মেয়াদ) শুধু `manage settings` অনুমতি থাকা admin বদলাতে পারেন, আবার password দিয়ে; প্রতিটি বদল activity log-এ। Server-এ যাচাই: ধাপের হার সর্বনিম্নের কম আর উপরের ধাপে বেশি নয়, আর কোনো ধাপ শিল্পীর নিজের হারের চেয়ে বেশি নেয় না। হিসাব bcmath-এ (পয়সার ভুল নেই)।
- চুক্তির version এখন দুই ভাষার লেখা মিলিয়ে, তাই ভাষা বদলালে version বদলায় না; নিয়ম বা লেখা বদলালে বদলায়, আর অনুমোদিত শিল্পীকে dashboard-এ নতুন চুক্তি মেনে নিতে বলা হয় (সময়, IP, ভাষা আর পুরো লেখা রাখা থাকে)।
- অনুসরণ (follow): login লাগে, মিনিটে ৩০ বার, একজন একবারই (database-এ unique), নিজেকে অনুসরণ করা যায় না; সংখ্যাটা প্রতিবার গুনে বসানো হয়, তাই বারবার চাপলেও বাড়ে না।
- Coupon পাতা শুধু `manage coupons` অনুমতি থাকা admin দেখে; coupon মোছা যায় না, শুধু বন্ধ করা যায় (ইতিহাস থাকে)।
- CSRF সুরক্ষা (Laravel default), session cookie `HttpOnly` ও `SameSite=Lax`, session data encrypted।
- Markdown থেকে HTML বানানোর সময় raw HTML বাদ দেওয়া হয় (XSS ঠেকাতে)।
- সব response-এ security header (PHP-র version জানানো `X-Powered-By` বাদ): `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`; login থাকলে `Cache-Control: no-store`; HTTPS-এ `Strict-Transport-Security`।

### নজরদারি
- Activity log: শিল্পকর্ম, দাম, শিল্পী, user, setting, টাকা পাওয়ার তথ্য ও NID (শুধু শেষ ৪ সংখ্যা), coupon আর registration fee কে কখন বদলেছে; login, ব্যর্থ login, role বদল।

## Live server-এ যাওয়ার আগে (অবশ্যই)
- [ ] `.env`: `APP_ENV=production`, `APP_DEBUG=false` (না হলে ভুলের পাতায় গোপন তথ্য দেখা যায়)
- [ ] নতুন `APP_KEY`, আর সেটা নিরাপদ জায়গায় লিখে রাখা। **Key হারালে encrypted account নম্বর আর পড়া যাবে না।**
- [ ] HTTPS (SSL certificate), `SESSION_SECURE_COOKIE=true`
- [ ] Database-এর আলাদা user, শুধু এই database-এ অনুমতি; root password দেওয়া
- [ ] `storage` আর `.env` বাইরে থেকে দেখা যায় না (web root শুধু `public/`)
- [ ] Backup কম্পিউটারের বাইরে কপি, `BACKUP_ARCHIVE_PASSWORD` দেওয়া
- [ ] Admin-দের জন্য 2FA (পরিকল্পনায় আছে)
- [ ] Payment gateway-এর callback-এ signature যাচাই (gateway যোগ করার ধাপে)
- [ ] `php.ini`-এ `expose_php=Off`, `display_errors=Off`
- [ ] `composer audit` ও `npm audit` চালিয়ে দেখা
- [ ] Content-Security-Policy header (Vite build-এর সাথে মিলিয়ে)

## এখনো বাকি (পরের ধাপে)
- পুরনো quick-sale route (`/sell-item`) এখনো আছে (login লাগে); Phase 3-এ আসল cart/checkout এলে এটা সরানো হবে।
