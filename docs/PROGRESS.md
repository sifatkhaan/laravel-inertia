# বর্ণবিলাস: কাজের অগ্রগতি

পুরো পরিকল্পনা: [PLAN.md](PLAN.md)। প্রতিটা ধাপ শেষ হলে এখানে টিক পড়বে, commit-এর লিংক থাকবে, আর GitHub-এ push হবে।

**অগ্রগতি: 18 / 45 ধাপ (40%)**

```
[██████████████████░░░░░░░░░░░░░░░░░░░░░░░░░░░] 40%
```

হিসাবের নিয়ম: প্রতিটা ধাপ সমান ধরা (মোট ৪৫টা)। কিছু ধাপ বড়, কিছু ছোট, তাই এটা মোটামুটি হিসাব।
চিহ্ন: ✅ শেষ · 🔄 চলছে · ⬜ বাকি · ⏸️ আপনার কাছ থেকে কিছু দরকার

| Phase | শেষ / মোট |
|---|---|
| 0. ভিত্তি | 9 / 9 |
| 1. Artist onboarding | 7 / 7 |
| 2. Catalogue ও media | 2 / 8 |
| 3. কেনাকাটা ও delivery | 0 / 9 |
| 4. টাকার হিসাব | 0 / 3 |
| 5. আস্থা ও বাড়তি | 0 / 5 |
| 6. Launch | 0 / 5 |

---

## Phase 0: ভিত্তি

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 0.1 | Laravel 12 + Inertia 2-এ upgrade, নতুন app কাঠামো, GD/intl চালু | ✅ | `6135f1d` |
| 0.2 | Role ও permission (customer, artist, admin, moderator) | ✅ | `38fb7bb` |
| 0.3 | নতুন database কাঠামো (সব মূল table ও model) | ✅ | `867eede` |
| 0.4 | পুরনো data নতুন কাঠামোয় আনা + নতুন demo seeder | ✅ | `d5786ce` |
| 0.5 | Auth: register, login, email যাচাই, password reset, profile | ✅ | `0a53114` |
| 0.6 | Queue + media library (ছবি process-এর ভিত্তি) | ✅ | `2a078d3` |
| 0.7 | Design system: রং, font, layout, admin theme | ✅ | `1fc9d1e` |
| 0.8 | দুই ভাষা (বাংলা default + English) | ✅ | `8202768` |
| 0.9 | স্বয়ংক্রিয় backup + activity log | ✅ | `1af133c` |

## Phase 1: Artist onboarding

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 1.1 | Artist sign up (ধাপে ধাপে profile ফর্ম) + Artist Agreement | ✅ | `89981c9` |
| 1.2 | Payout তথ্য: bKash/Nagad/Rocket/ব্যাংক (encrypted) | ✅ | `34fe65e` |
| 1.3 | NID যাচাই (private ফাইল) | ✅ | `3b89f4b` |
| 1.4 | Registration fee ৳১০০০ (বকেয়া/মওকুফ) + coupon | ✅ | `79d3b72` |
| 1.5 | Admin: artist approve/reject, artist অনুযায়ী commission | ✅ | `a46b8eb` |
| 1.6 | Artist dashboard কাঠামো + public artist page | ✅ | `bccd075` |
| 1.7 | দামি জিনিসে commission-এর ধাপ/সর্বোচ্চ সীমা + চুক্তিতে bypass-বিরোধী ধারা | ✅ | `eb05366` |

## Phase 2: Catalogue ও media

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 2.1 | Artist-এর artwork যোগ/সম্পাদনা (draft → review-এ পাঠানো) | ✅ | `bc1a833` |
| 2.2 | ছবি process: সাইজ, WebP, watermark, রং, duplicate hash | ✅ | `3fb87f8` |
| 2.3 | ভিডিও process (FFmpeg) | ⏸️ FFmpeg install দরকার | |
| 2.4 | 3D model viewer + 360° spin | ⬜ | |
| 2.5 | Admin artwork approval queue (+ duplicate সতর্কতা) | ⬜ | |
| 2.6 | Storefront: তালিকা, সব filter, sort | ⬜ | |
| 2.7 | Product page: gallery, ভিডিও, 3D, artist card, সম্পর্কিত কাজ | ⬜ | |
| 2.8 | Search + SEO (slug, meta, Facebook preview, sitemap) | ⬜ | |

## Phase 3: কেনাকাটা ও delivery

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 3.1 | Cart ও wishlist | ⬜ | |
| 3.2 | ঠিকানা + shipping charge (ঢাকা/বাইরে, fragile) | ⬜ | |
| 3.3 | Checkout: COD + হাতে bKash/Nagad | ⏸️ merchant নম্বর দরকার | |
| 3.4 | Order → artist অনুযায়ী shipment ভাগ, admin payment যাচাই | ⬜ | |
| 3.5 | Artist fulfilment: confirm, pack (ছবি), courier, tracking | ⬜ | |
| 3.6 | Customer account: order, tracking, invoice | ⬜ | |
| 3.7 | Notification: email + SMS | ⬜ | |
| 3.8 | দামি শিল্পকর্মের delivery: দাম অনুযায়ী স্তর, OTP, অবস্থার রেকর্ড, বীমা, white-glove | ⬜ | |
| 3.9 | Platform-এর ভেতরে message (নম্বর ঢাকা), দাম প্রস্তাব, দেখার appointment | ⬜ | |

## Phase 4: টাকার হিসাব

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 4.1 | Commission + artist ledger | ⬜ | |
| 4.2 | Escrow + payout request ও admin payout | ⬜ | |
| 4.3 | Return ও refund | ⬜ | |

## Phase 5: আস্থা ও বাড়তি

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 5.1 | Review (verified purchase) + প্রশ্নোত্তর | ⬜ | |
| 5.2 | Copyright report + Certificate of Authenticity | ⬜ | |
| 5.3 | Artist follow + customer coupon | ⬜ | |
| 5.4 | Report ও CSV export | ⬜ | |
| 5.5 | (ঐচ্ছিক) Print/limited edition + custom commission | ⬜ | |

## Phase 6: Launch

| # | ধাপ | অবস্থা | Commit |
|---|---|---|---|
| 6.1 | Legal page + CMS (banner, page, blog) | ⬜ | |
| 6.2 | Payment gateway (SSLCommerz/bKash) | ⏸️ merchant চুক্তি দরকার | |
| 6.3 | Courier API (Steadfast/Pathao) স্বয়ংক্রিয় booking | ⏸️ merchant account দরকার | |
| 6.4 | Security ও performance review | ⬜ | |
| 6.5 | Production server-এ deploy | ⏸️ domain/hosting দরকার | |

---

## ইতিহাস

| তারিখ | ধাপ | কী হলো |
|---|---|---|
| 2026-12-08 | 0.1 | Laravel 9 → 12, Inertia 1 → 2, Vite 6, নতুন app কাঠামো |
| 2026-12-08 | 0.2 | চারটা role (customer, artist, moderator, admin) ও permission; admin অংশ এখন permission দিয়ে চলে |
| 2026-12-08 | 0.3 | ৩৫টা নতুন table ও model (artist, artwork, order, shipment, payment, ledger, review…); default settings: commission ১৫%, fee ৳১০০০। Browser-এ কিছু বদলায়নি, নতুন পাতা আসবে Phase 1 থেকে |
| 2026-12-08 | পরিকল্পনা | দামি শিল্পকর্মের নিরাপদ delivery আর platform bypass ঠেকানোর ৩টা নতুন ধাপ (1.7, 3.8, 3.9) যোগ হলো; মোট ৪৫ ধাপ। বিস্তারিত PLAN.md-এর ১৪ নম্বর অংশে |
| 2026-12-08 | 0.4 | পুরনো ১২টা item এখন artwork (একই নম্বর, তাই পুরনো লিংক চলে), author থেকে artist, subcategory এখন category-র ভেতরে; পুরনো table মুছে ফেলা। Browser-এ: product পাতায় মাপ, উপকরণ, artist-এর পরিচয় নতুনভাবে; artist-এর phone/email আর দেখায় না; admin-এ নতুন add form |
| 2026-12-08 | 0.5 | Register, email যাচাই, password ভুলে গেলে reset, profile ও password বদল; email বা mobile নম্বর দিয়ে login; block করা account ঢুকতে পারে না। Browser-এ: উপরে Login/Register, login থাকলে Profile/Logout; নতুন login ও register পাতা |
| 2026-12-08 | 0.6 | ছবি এখন media library-তে: আসল ছবি private জায়গায় থাকে (কেউ সরাসরি download করতে পারে না), দেখানো হয় ছোট WebP কপি (বড় ১৮০০, মাঝারি ১০০০, ছোট ৪০০ px)। ১২টা ছবির আসল ৫১MB, সব WebP মিলে ৫.৪MB, তাই পাতা অনেক দ্রুত খোলে। ছবি ছোট করার কাজ queue-তে চলে, তাই `php artisan queue:work` চালু রাখতে হয়। Browser-এ: product পাতায় একাধিক ছবি থাকলে নিচে ছোট ছবির সারি; নতুন ছবি তৈরি হতে থাকলে "Image is being prepared…" লেখা (বাংলা হবে ধাপ 0.8-এ) |
| 2026-12-08 | 0.7 | নতুন "শান্ত গ্যালারি" design: off-white পটভূমি, sage সবুজ, terracotta "কিনুন" বোতাম; শিরোনামে Cormorant/Noto Serif Bengali, লেখায় Inter/Hind Siliguri (font এখন নিজেদের server থেকে আসে)। হোম পাতায় এখন আসল artwork (সবচেয়ে নতুনটা বড় করে, তারপর New arrivals), category ও product পাতা নতুনভাবে, দাম লাখের হিসাবে (৳ 2,50,000)। Admin-ও একই রঙে; admin-এ "Design system" পাতায় সব রং আর বোতাম এক জায়গায় দেখা যায় |
| 2026-12-08 | 0.8 | পুরো সাইট এখন বাংলায় (default), header-এর বোতামে English। সংখ্যা আর দাম বাংলা অঙ্কে (৳ ২,২০০), তারিখ বাংলায়; ভুলের বার্তা, login-এর বার্তা আর ইমেইলও বাংলায়। Login করা থাকলে বেছে নেওয়া ভাষা account-এ মনে থাকে, ইমেইলও যায় সেই ভাষায়। Category ও artwork-এর বাংলা নাম দেখায় (না থাকলে English); admin-এর artwork form-এ বাংলা শিরোনাম ও বিবরণের ঘর। কোনো লেখার বাংলা অনুবাদ বাদ পড়লে test ধরিয়ে দেয় |
| 2026-12-08 | 0.9 | প্রতি রাতে database আর সব আসল ছবি/ফাইলের backup (zip) `storage/app/backups`-এ, পুরনোগুলো নিজে থেকে মোছে; সমস্যা হলে ইমেইল (চালু রাখতে হয় `php artisan schedule:work`; restore-এর নিয়ম docs/BACKUP.md-এ)। কে কখন artwork, দাম, stock, artist, user, category বা setting বদলেছে আর কে login করেছে / ভুল password দিয়েছে / কাকে role দেওয়া হয়েছে, সব লেখা থাকে। Browser-এ: admin menu-তে নতুন "কার্যকলাপের খাতা" পাতা (শুধু admin দেখে) |
| 2026-12-08 | উন্নতি | Admin panel এখন ফোনে ঠিকমতো চলে: মেনু বাঁ পাশ থেকে খোলে (☰ বোতাম), artwork যোগের form ফোনে এক কলামে, tablet-এ দুই কলামে; table পাশে সরিয়ে দেখা যায় |
| 2026-12-09 | 1.1 | যে কেউ শিল্পী হওয়ার আবেদন করতে পারে। Browser-এ: header-এ নতুন "শিল্পকর্ম বিক্রি করুন" (/artists/join), সেখানে সুবিধা, ধাপ আর খরচ (commission ১৫%, fee ৳১,০০০)। আবেদন ৩ ধাপে: প্রোফাইল (নাম, পরিচয়, বিভাগ-জেলা, লিংক), ছবি (নিজের ছবি, কভার, ৩–৮টি কাজের ছবি; ফোন থেকে একটা একটা করে upload), আর শিল্পী চুক্তি (টিক + পুরো নাম সই)। পাঠানোর পর "যাচাই করা হচ্ছে" পাতা, আবেদন আর বদলানো যায় না। চুক্তির ঠিক যে লেখাটা মেনে নিয়েছে, সেটা সময়, IP আর ভাষাসহ রাখা থাকে। আবেদনের জন্য ইমেইল নিশ্চিত থাকা লাগে |
| 2026-12-09 | 1.2 | আবেদনে নতুন ধাপ "টাকা পাওয়ার তথ্য" (ছবির পরে, চুক্তির আগে): bKash, Nagad, Rocket বা ব্যাংক। Account নম্বর encrypted থাকে, কোথাও শুধু শেষ ৪ সংখ্যা দেখায়; পাতাটা খোলার আগে আবার password চায় (login-এর পর ১৫ মিনিট লাগে না); তথ্য বদলালে ইমেইল যায়; একই account দুই শিল্পী দিলে ধরা পড়ে। পুরো সাইটে: security header, session encrypted, form থেকে status/মালিক বদলানো বন্ধ, quick sale-এ এখন login লাগে। নিয়মগুলো docs/SECURITY.md-এ |
| 2026-12-09 | 1.3 | আবেদনে নতুন ধাপ "পরিচয়" (টাকা পাওয়ার তথ্যের পরে, চুক্তির আগে): NID নম্বর (১০/১৩/১৭ সংখ্যা), NID-তে যেভাবে নাম, জন্ম তারিখ (বয়স ১৮+), আর NID-এর দুই পাশের ছবি। NID নম্বর ও জন্ম তারিখ encrypted, কোথাও শুধু শেষ ৪ সংখ্যা; একই NID দুই account-এ দিলে ধরা পড়ে। ছবি থেকে ফোনের GPS/EXIF তথ্য মুছে, ফাইলটাই encrypted করে private জায়গায় রাখা হয়; শুধু মালিক "সংরক্ষিত ছবি দেখুন" দিয়ে দেখতে পারে। পাতাটা খুলতে আবার password লাগে। ইমেইল পরীক্ষার command: `php artisan mail:test` |
| 2026-12-09 | 1.4 | আবেদনে নতুন ধাপ "নিবন্ধন ফি" (পরিচয়ের পরে, চুক্তির আগে): ৳১,০০০ এককালীন, এখন কিছু দিতে হয় না, "বকেয়া" হিসেবে লেখা থাকে। কুপন কোড দিলে ছাড় (শতাংশ, নির্দিষ্ট টাকা বা পুরো ফ্রি → "মওকুফ")। আবেদন পাঠানোর মুহূর্তে কুপন গোনা হয় আর ফি স্থির হয়ে যায়; এর মধ্যে কুপন শেষ হলে পুরো ফি-তে ফিরে বলে দেয়। আবেদনের অবস্থা পাতায় ফি দেখায়। Admin menu-তে নতুন "কুপন" পাতা: কুপন তৈরি (সীমা, মেয়াদ, নির্দিষ্ট শিল্পীর জন্য), চালু/বন্ধ। ফি এখন এক জায়গায় (registration plan)। প্রতিটি route-এর আলাদা rate limit (আগে ছবি upload-এর পর পরের ধাপ আটকে যেতে পারত) |
| 2026-12-09 | 1.5 | Admin menu-তে নতুন "শিল্পী" পাতা: যাচাইয়ের অপেক্ষায় থাকা আবেদন (পুরনোটা আগে), অনুমোদিত, ফেরত পাঠানো, স্থগিত; নাম/ইমেইলে খোঁজা। শিল্পীর পাতায় প্রোফাইল, কাজের ছবি, account, টাকা পাওয়ার তথ্য, NID (শেষ ৪ সংখ্যা + কার্ডের ছবি), চুক্তির সই, ফি আর ইতিহাস; একই NID বা account আরেকজন দিলে সতর্কবার্তা। অনুমোদনের সময় commission (ন্যূনতম ১৫%-এর নিচে নয়) আর ফি: মওকুফ / কমানো / পরে আদায়। ফেরত পাঠানো ও স্থগিত করায় কারণ লাগে, শিল্পী ইমেইল পান; স্থগিত শিল্পী আবার চালু করা যায়। পাতাটা খোলার আগে আবার password চায়, NID ছবি খুললে log-এ লেখা থাকে |
| 2026-12-09 | 1.6 | অনুমোদিত শিল্পীর নিজের dashboard (`/artist`): বিক্রিতে থাকা কাজ, অনুসারী, তোলার মতো টাকা, রেটিং, commission (আপনি কত পান), নিবন্ধন ফি, টাকা পাওয়ার তথ্য (শেষ ৪ সংখ্যা) আর যাচাইয়ের অবস্থা; menu-তে পরের অংশগুলো (শিল্পকর্ম, অর্ডার, আয়, রিভিউ) "শীঘ্রই" হিসেবে। Header-এ "শিল্পী ড্যাশবোর্ড" লিংক। Public শিল্পী পাতা (`/artists/{নাম}`): কভার, ছবি, জেলা, পরিচয়, লিংক, সব কাজ, অনুসরণ বোতাম ও অনুসারী সংখ্যা; শুধু অনুমোদিত শিল্পীর। শিল্পকর্মের পাতায় শিল্পীর নামে চাপলে তাঁর পাতা। স্থগিত শিল্পীর dashboard আর কাজ দুটোই সাথে সাথে বন্ধ |
| 2026-12-09 | 1.7 | দামি কাজে commission কম: দামের ৳১,০০,০০০-এর উপরের অংশে ১০% (শিল্পীর নিজের হারের চেয়ে বেশি কখনো নয়), চাইলে প্রতি শিল্পকর্মে সর্বোচ্চ সীমা। Admin menu-তে নতুন "কমিশনের নিয়ম" পাতা (আবার password চায়): সর্বনিম্ন ও সাধারণ হার, ধাপ, সর্বোচ্চ সীমা, বাইরে লেনদেন নিষেধের মেয়াদ, আর টাকায় উদাহরণ। শিল্পী চুক্তিতে নতুন ধারা: ক্রেতা পাওয়ার পর ১২ মাস তাঁর সাথে সব লেনদেন platform-এ; ভাঙলে সতর্কতা → commission জরিমানা → স্থগিত। চুক্তি বদলালে অনুমোদিত শিল্পী dashboard-এ সতর্কবার্তা পান আর নতুন চুক্তি মেনে নেন। Dashboard-এ "একটা বিক্রিতে আপনি কত পান" উদাহরণ; যোগ দেওয়ার পাতায় দামি কাজের হার। Public শিল্পী পাতা থেকে website ও social link সরানো (ক্রেতা শুধু platform-এ যোগাযোগ করবেন) |
| 2026-12-09 | 2.1 | শিল্পীর menu-তে "আমার শিল্পকর্ম" চালু, dashboard-এ "শিল্পকর্ম যোগ করুন" বোতাম। শিল্পকর্ম যোগ: বাংলা/English শিরোনাম ও বিবরণ, বিভাগ, ধরন, উপকরণ, মাপ, ওজন, ফ্রেম/ভঙ্গুর, পাঠাতে কত দিন, দাম (লিখতেই "আপনি পাবেন" দেখায়) আর ঐচ্ছিক আগের দাম। Save করার পর ছবি: একটা একটা করে, সর্বোচ্চ ১০টা, ছোট দিক ১৫০০px-এর কম হলে নেয় না; প্রধান ছবি বাছা যায়। খসড়া → যাচাইয়ে পাঠানো (ছবি আর নতুন চুক্তি লাগে) → বিক্রি চলছে / বদল চাওয়া / গ্রহণ হয়নি। পাঠানোর পর বিবরণ ও ছবি বদলানো যায় না (ফিরিয়ে নেওয়া যায়); বিক্রিতে থাকলে শুধু দাম বদলায়, লুকানো ও আবার বিক্রিতে দেওয়া যায়। তালিকায় অবস্থা অনুযায়ী ভাগ। অনুমোদনের admin পাতা ধাপ ২.৫-এ |
| 2026-12-09 | 2.2 | শিল্পকর্মের ছবি save-এর আগে সোজা করে নতুন করে বানানো হয় (ফোনের GPS, model, মালিকের নাম কিছুই থাকে না)। Public ছবি তিন মাপে (১৬০০/৮০০/৪০০px, WebP); বড়টায় হালকা watermark "BORNO BILASH © শিল্পীর নাম"। দোকানের ছবিতে right-click save, টেনে নেওয়া আর ফোনে long-press save বন্ধ। প্রতিটা ছবির fingerprint: অন্য শিল্পকর্মের কপি হলে যাচাই দলের জন্য চিহ্ন আর security log; একই শিল্পকর্মে একই ছবি দুবার নেয় না। প্রধান রং আর রঙের পরিবার (লাল, নীল…) বের করে রাখা হয়, ২.৬-এর রং filter-এর জন্য। ছবি তৈরি শেষ না হলে যাচাইয়ে পাঠানো যায় না। আগের ১২টা ছবিও process করা হয়েছে (`php artisan artworks:process-images --resize`) |
