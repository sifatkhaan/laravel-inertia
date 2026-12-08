# বর্ণবিলাস (Borno Bilash): শিল্পীদের Art Marketplace, পূর্ণাঙ্গ পরিকল্পনা

> অবস্থা: সিদ্ধান্ত নেওয়া হয়েছে (১৩ নম্বর অংশ), কাজ চলছে। অগ্রগতি: [PROGRESS.md](PROGRESS.md)।
> তারিখ: 2026-12-08

---

## ১. লক্ষ্য এক নজরে

একটা **multi-vendor marketplace** যেখানে:
- **Artist** sign up করে (registration fee দিয়ে, প্রয়োজনে ছাড়/ফ্রি), payout তথ্য দেয়, artwork upload করে।
- **Admin** artist আর প্রতিটা artwork approve করে, commission কাটে, artist-কে টাকা পাঠায়।
- **Customer** artwork দেখে, filter করে, কেনে, order ট্র্যাক করে, review দেয়।
- ছবি, ভিডিও আর 3D model ঠিকমতো process আর সুরক্ষিত হয়।

আপনার দেওয়া ১২টা পয়েন্টের সবগুলো নিচে আছে। আপনি যা বলেননি কিন্তু দরকার, সেগুলো **[প্রস্তাব]** দিয়ে চিহ্নিত।

---

## ২. Technical ভিত্তি (Phase 0-তে করতে হবে)

| বিষয় | এখন | প্রস্তাব | কেন |
|---|---|---|---|
| Laravel | 9.52 (2024-এ support শেষ) | **Laravel 12** | Security update পায় না; নতুন package-গুলো 9 support করে না। PHP 8.2 আছে, তাই upgrade সম্ভব। |
| Inertia | v1 | **Inertia v2** | Deferred props, prefetch, infinite scroll; বড় catalogue-এ কাজে লাগবে। |
| Auth | হাতে লেখা login | **Laravel Breeze (React + Inertia)** ভিত্তি করে | Register, email verify, password reset, profile তৈরি পাওয়া যায়। |
| Role/permission | `users.role` string | **spatie/laravel-permission** | customer / artist / admin / (moderator) আলাদা permission। |
| ছবি | GD বন্ধ | `php.ini`-এ **GD** (অথবা Imagick) চালু + **spatie/laravel-medialibrary** + **Intervention Image v3** | Thumbnail, responsive সাইজ, WebP, watermark স্বয়ংক্রিয়। |
| ভিডিও | কাঁচা MP4 সরাসরি | **FFmpeg** (install লাগবে) + **pbmedia/laravel-ffmpeg**, queue-তে | MP4 (H.264) compress, poster image, ছোট preview। |
| Queue | `sync` | `database` (এখন), পরে Redis | ছবি/ভিডিও process, email, SMS background-এ। |
| Search/filter | MySQL `where` | শুরুতে MySQL + index; catalogue বড় হলে **Laravel Scout + Meilisearch** | Typo-tolerant search আর দ্রুত facet filter। |
| Storage | `public` disk | Dev-এ local; Production-এ **S3-compatible** (Cloudflare R2 / DigitalOcean Spaces) + CDN | মূল (original) ফাইল private, শুধু process করা কপি public। |
| Audit | নেই | **spatie/laravel-activitylog** | Approval, payout, status বদল কে কখন করল। |
| Test | 16টা feature test | প্রতিটা flow-এর জন্য test | টাকা-পয়সার জায়গায় test বাধ্যতামূলক। |

---

## ৩. ব্যবহারকারীর ধরন ও ফিচার

### ৩.১ Customer (পয়েন্ট ২, ৩)
- Register / login (email + phone), email verify, password reset। **[প্রস্তাব]** Google login ঐচ্ছিক।
- **[প্রস্তাব]** Guest checkout (account ছাড়া কেনা): conversion বাড়ায়।
- Browse, search, filter (৪ নম্বর অংশ দেখুন)।
- Product page:
  - ছবির gallery (zoom, কিন্তু watermark করা মাঝারি resolution)
  - **শিল্পের বিবরণ**: মাধ্যম, উপকরণ, মাপ, ওজন, বছর, original নাকি print, framed কিনা, শিল্পীর গল্প/অনুপ্রেরণা
  - **Artist card**: নাম, ছবি, rating, অন্যান্য কাজ, follow বাটন
  - **Video tab**: artist-এর making/process ভিডিও
  - **3D viewer**: sculpture-এর জন্য (৪.২ দেখুন)
  - Stock / availability, delivery-র আনুমানিক সময়
  - Review ও rating, **[প্রস্তাব]** প্রশ্নোত্তর (Q&A)
  - "এই artist-এর আরো কাজ" আর "একই ধরনের শিল্প"
- Cart, **wishlist**, **[প্রস্তাব]** recently viewed।
- Checkout: ঠিকানা (বিভাগ/জেলা/উপজেলা), shipping, gift wrap, coupon, payment।
- My account: order history, **order tracking**, invoice download, ঠিকানা বই, wishlist, review।
- **Review**: শুধু যে কিনেছে এবং delivered হয়েছে সে দিতে পারবে (verified purchase), ছবিসহ; admin moderate করবে।
- **[প্রস্তাব]** Return/refund request (নির্দিষ্ট দিনের মধ্যে, কারণ ও ছবিসহ)।
- **[প্রস্তাব]** Custom commission request: customer কোনো artist-কে নিজের মতো ছবি আঁকানোর অনুরোধ (Phase 5, ঐচ্ছিক)।
- Notification: email + **SMS** (order placed, shipped, delivered)। Bangladesh-এ SMS খুব কার্যকর।

### ৩.২ Artist (পয়েন্ট ৬, ৭, ৮)
- **Sign up flow:**
  1. Account তৈরি → 2. Profile (display নাম, bio, জেলা, social link, profile/cover ছবি, portfolio-র নমুনা)
  3. **Payout তথ্য**: bKash / Nagad / Rocket (নম্বর + নাম) অথবা ব্যাংক (account নাম, নম্বর, ব্যাংক, শাখা, routing number)। **Encrypted** অবস্থায় রাখা হবে।
  4. **[প্রস্তাব]** পরিচয় যাচাই (NID নম্বর + ছবি, private storage): টাকা পাঠানোর আগে প্রতারণা ঠেকাতে।
  5. **Registration fee** payment (coupon/ছাড় প্রয়োগ করে; ১০০% ছাড় হলে payment ছাড়াই এগোবে)
  6. Admin approval-এর অপেক্ষা → approved হলে artwork upload করা যাবে।
- **Artist dashboard:**
  - Artwork যোগ/সম্পাদনা (draft → review-এ পাঠানো → approved/rejected-কারণসহ)
  - ছবি (একাধিক), ভিডিও, 3D model upload; upload progress
  - Stock, দাম, ছাড়
  - **Order fulfil**: নতুন order confirm করা, pack করা, courier-এ হস্তান্তর
  - **আয়ের হিসাব (ledger)**: কোন বিক্রিতে কত, commission কত কাটা গেল, কত টাকা তোলার যোগ্য
  - **Payout request** আর তার ইতিহাস
  - Review দেখা ও জবাব দেওয়া
  - **[প্রস্তাব]** সাধারণ analytics: view, wishlist, বিক্রি
- **Public artist page** (`/artists/{slug}`): bio, সব কাজ, rating, follower।

### ৩.৩ Admin (পয়েন্ট ৬, ৮, ১০)
- Dashboard: আজকের বিক্রি, pending approval, pending payout, নতুন report।
- **Artist approval**: profile, NID, payout তথ্য দেখে approve/reject (কারণসহ), suspend।
- **Artwork approval**: queue, পাশাপাশি সব ছবি/ভিডিও/3D দেখে approve/reject/পরিবর্তন চাওয়া; duplicate/copy সন্দেহ হলে সতর্কবার্তা (৬ নম্বর অংশ)।
- **Registration fee**: plan তৈরি (যেমন এককালীন বা বাৎসরিক), দাম; **coupon** (শতাংশ, নির্দিষ্ট টাকা, ১০০% ফ্রি; নির্দিষ্ট artist-এর জন্য বা সবার জন্য; মেয়াদ ও ব্যবহারের সীমা)।
- **Commission**: settings-এ একটা **ন্যূনতম (default) হার** (শুরুতে ১৫%, admin বদলাতে পারবে)। প্রতিটা artist-এর সাথে আলোচনা করে আলাদা হার ঠিক করা যাবে, কিন্তু ন্যূনতম হারের নিচে না। Artist তার dashboard-এ নিজের হার দেখতে পাবে; হার বদলালে কে, কখন, আগের হার কত ছিল তা log-এ থাকবে।
- Order, shipment, return/refund, dispute পরিচালনা।
- **Payout**: request তালিকা → টাকা পাঠিয়ে transaction ID লিখে "paid" করা।
- Review moderation, copyright report সমাধান।
- Category, মাধ্যম, উপকরণ, style, tag, shipping charge, settings।
- CMS: home slider, banner, static page (About, Terms, Privacy, Artist Agreement, Return Policy)।
- Activity log।

---

## ৪. Product, filter ও 3D (পয়েন্ট ৪)

### ৪.১ Filter: আপনার আছে + প্রস্তাব
**আছে:** category, subcategory, orientation (portrait/landscape), দাম।

**যোগ করা উচিত:**
| Filter | কেন |
|---|---|
| **Artist** | নির্দিষ্ট শিল্পীর ভক্ত |
| **ধরন (type)**: painting, sketch, sculpture, photography, digital, print, craft | মূল ভাগ |
| **মাধ্যম/উপকরণ**: watercolor, oil, acrylic, ink, clay, metal, wood… | শিল্পপ্রেমীরা এভাবেই খোঁজে |
| **Style**: realism, abstract, folk, contemporary, minimal… | |
| **বিষয় (subject)**: প্রকৃতি, গ্রাম, মানুষ, আধ্যাত্মিক, প্রাণী… (tag) | |
| **মাপ**: ছোট / মাঝারি / বড় (cm সীমা দিয়ে) | দেয়ালে কোথায় বসবে |
| **Orientation**: portrait / landscape / **square** | square যোগ |
| **রং (dominant color)**: upload-এর সময় ছবি থেকে স্বয়ংক্রিয়ভাবে বের করা | ঘর সাজানোর জন্য জনপ্রিয় |
| **Original নাকি print** | |
| **Framed / unframed** | |
| **Availability**: stock-এ আছে / sold | |
| **Rating** (৪★+) | |
| **ছাড়ে আছে** | |
| **Artist-এর জেলা** | স্থানীয় শিল্পী খোঁজা, দ্রুত delivery |
| **Ready to ship** (X দিনের মধ্যে) | |
| **Sort**: নতুন, দাম কম→বেশি, বেশি→কম, জনপ্রিয়, rating | |

URL-এ filter থাকবে (share করা যাবে), mobile-এ drawer-এ।

### ৪.২ 3D ও sculpture
- Artist **GLB/glTF** ফাইল upload করবে (সর্বোচ্চ ধরুন 30 MB)।
- Product page-এ Google-এর **`<model-viewer>`** web component: ঘোরানো, zoom, আর মোবাইলে **AR** (ঘরে বসিয়ে দেখা)।
- যাদের 3D model নেই: **360° spin**: চারদিক থেকে তোলা ১২–৩৬টা ছবি দিয়ে ঘোরানো যায় এমন viewer। sculpture artist-দের জন্য এটা সহজ।

### ৪.৩ Original বনাম print **[প্রস্তাব, পরে]**
**Original** = artist-এর হাতে আঁকা আসল ছবিটা। এটা একটাই, একবার বিক্রি হলে শেষ।
**Print** = সেই ছবির উচ্চমানের ছাপা কপি (ভালো কাগজ বা canvas-এ)। একই ছবি অনেকবার বিক্রি করা যায়, দাম original-এর চেয়ে অনেক কম। **Limited edition print** মানে নির্দিষ্ট সংখ্যক কপি (যেমন ২০টা), প্রতিটায় "৩/২০" নম্বর আর artist-এর সই থাকে।

লাভ: যে customer original কিনতে পারবে না, সে কম দামে print কিনতে পারবে; artist-এর আয় বাড়ে। Database-এ `artwork_variants` দিয়ে এখনই জায়গা রাখা হচ্ছে, কিন্তু ফিচারটা **Phase 5-এ, ঐচ্ছিক**।

---

## ৫. Order থেকে delivery: পুরো flow (পয়েন্ট ৫)

একটা cart-এ একাধিক artist-এর জিনিস থাকতে পারে, তাই একটা **order** ভাগ হয় artist অনুযায়ী **shipment**-এ।

```
Customer                Platform                         Artist               Courier
   │ cart → checkout       │                                │                     │
   │──── payment ─────────▶│ payment gateway যাচাই            │                     │
   │                       │ order: PAID                     │                     │
   │                       │── নতুন order notification ─────▶│                     │
   │                       │                                 │ confirm (২৪-৪৮ ঘণ্টা)│
   │                       │                                 │ pack, ছবি তোলা        │
   │                       │◀──────── PACKED ────────────────│                     │
   │                       │── courier booking (API) ────────────────────────────▶│
   │◀─ SMS: shipped + tracking ─│                             │     pickup → transit│
   │◀──────────────────────────────── DELIVERED ──────────────────────────────────│
   │                       │ return window (ধরুন ৭ দিন)                            │
   │                       │ COMPLETED → artist-এর balance-এ টাকা জমা              │
   │ review দিতে পারবে       │                                 │ payout request      │
```

**Shipment status:** `pending` → `confirmed` → `packed` → `picked_up` → `in_transit` → `out_for_delivery` → `delivered` → `completed`
শাখা: `cancelled` (artist বা customer), `delivery_failed`, `return_requested` → `returned` → `refunded`

**Order payment status:** `unpaid` → `paid` → (`partially_refunded` / `refunded`); COD হলে `cod_pending` → delivery-তে `paid`।

**নিয়ম:**
- Artist নির্দিষ্ট সময়ে confirm না করলে order auto-cancel আর customer-এর refund।
- Stock কমবে payment হলেই (lock দিয়ে, যা এখন আছে); cancel হলে ফেরত।
- প্রতিটা status বদল `order_status_histories`-এ লেখা, customer-কে email/SMS।
- **Escrow**: টাকা সাথে সাথে artist পায় না; delivered + return window শেষ হলে "উত্তোলনযোগ্য" হয়। প্রতারণা আর refund-এর ঝুঁকি কমে।
- Invoice PDF (customer) আর packing slip (artist)।
- **Courier: Steadfast + Pathao** (দুটোই, প্রতিটা shipment-এ বেছে নেওয়া যাবে)।
  - **Pathao**: fragile পণ্য delivery তাদের নিয়মিত সেবার অংশ, শহরে same-day/express আছে। ভাঙার ঝুঁকিপূর্ণ জিনিস (কাচের frame, sculpture) আর ঢাকার ভেতরে ডিফল্ট।
  - **Steadfast**: ৬৪ জেলা, ৪৯৫ উপজেলায় পৌঁছায়, API setup সহজ। ঢাকার বাইরে আর সাধারণ (না-ভাঙা) প্যাকেটে ডিফল্ট।
  - দুই courier-ই বলে **packaging পাঠানোর দায়িত্ব sender-এর**; খারাপ packing-এ ভাঙলে courier দায় নেয় না। তাই:
    - Artwork-এ `is_fragile` (কাচ/sculpture) চিহ্ন; fragile হলে বাড়তি packaging charge আর Pathao ডিফল্ট।
    - Artist-দের জন্য **packaging নির্দেশিকা** (bubble wrap, corner guard, কাচে masking tape-এ X, শক্ত বাক্স, "FRAGILE" লেবেল); dashboard-এ দেখানো।
    - Artist "packed" করার আগে প্যাকেটের ছবি upload বাধ্যতামূলক (ক্ষতি হলে প্রমাণ)।
    - Declared value দিয়ে booking, যাতে ক্ষতিপূরণ দাবি করা যায়।
  - Code-এ একটা **courier interface** (`CourierService`) থাকবে, তাই পরে RedX/Paperfly যোগ করা সহজ।
  - শুরুতে admin/artist হাতে tracking নম্বর বসাবে; merchant account হলে API দিয়ে স্বয়ংক্রিয় booking ও tracking।
- **দামি শিল্পকর্ম** (যেমন ২-৫ লাখ টাকা) সাধারণ courier-এ যাবে না। দাম অনুযায়ী delivery-র স্তর, OTP, বীমা ইত্যাদি: **১৪ নম্বর অংশ** দেখুন।

---

## ৬. টাকার হিসাব (পয়েন্ট ৭, ৮)

- **Payment: ধাপে ধাপে।** Code-এ একটা `PaymentGateway` interface থাকবে, যাতে পরে gateway যোগ করলে বাকি কিছু বদলাতে না হয়।
  - **শুরুতে (gateway ছাড়া):**
    - **Artist registration**: payment ছাড়াই। Fee (৳১০০০) হিসাবে "বকেয়া" হিসেবে লেখা থাকবে; admin approve করার সময় "মওকুফ", "ছাড়" বা "পরে আদায়" বেছে নেবে।
    - **Customer order**: **Cash on Delivery** + **হাতে bKash/Nagad** (customer নির্দিষ্ট নম্বরে Send Money করে Transaction ID লেখে, admin মিলিয়ে "paid" করে)।
  - **পরে (পরিচিতি পেলে):** **SSLCommerz** (card, bKash, Nagad, Rocket, net banking এক জায়গায়) অথবা সরাসরি **bKash PGW**। Live-এর জন্য trade license ও merchant চুক্তি লাগবে (আপনাকে করতে হবে)। চালু হলে registration fee-ও online-এ নেওয়া যাবে।
- **COD (Cash on Delivery)**: দামি art-এ ঝুঁকিপূর্ণ; প্রস্তাব: নির্দিষ্ট দামের নিচে COD, উপরে অগ্রিম।
- **Commission**: প্রতিটা order item-এ বিক্রির সময়ের হার snapshot করে রাখা (পরে হার বদলালেও পুরনো হিসাব ঠিক থাকবে)।
- **Ledger** (`artist_transactions`): প্রতিটা জমা/খরচ আলাদা লাইন: বিক্রি (+), commission (−), refund (−), payout (−), adjustment (±)। Balance সবসময় ledger থেকে হিসাব হয়; কখনো সরাসরি সংখ্যা বদলানো হয় না।
- **Payout**: artist request করে (ন্যূনতম সীমা, যেমন ৳৫০০) → admin bKash/ব্যাংকে পাঠায় → transaction ID বসিয়ে "paid"। স্বয়ংক্রিয় disbursement API পরে, merchant চুক্তি সাপেক্ষে।
- **Registration fee**: ৳১০০০, **এককালীন** (settings-এ বদলানো যাবে; পরে চাইলে বাৎসরিক plan)। Coupon দিয়ে ছাড় বা ১০০% ফ্রি। শুরুতে payment ছাড়াই registration (উপরে দেখুন); gateway চালু হলে online-এ।
- সব টাকা **decimal(12,2)**-এ, float কখনো না।
- Payout তথ্য ও NID Laravel-এর `encrypted` cast দিয়ে database-এ encrypted।

---

## ৭. Copyright ও কপি সুরক্ষা (পয়েন্ট ৯)

স্পষ্টভাবে বলি: **website-এ দেখানো কোনো ছবি ১০০% কপি ঠেকানো সম্ভব না** (screenshot নেওয়া যায়)। তাই লক্ষ্য হলো কপি করা কঠিন ও অলাভজনক করা, আর কপি হলে প্রমাণ ও ব্যবস্থা নেওয়া।

**প্রযুক্তিগত সুরক্ষা:**
1. **Original ফাইল কখনো public না**: private storage-এ; বাইরে শুধু ছোট/মাঝারি resolution (যেমন সর্বোচ্চ 1600px) দেখানো হয়।
2. **Watermark**: বড় preview-এ হালকা, স্বয়ংক্রিয় watermark (site-এর নাম + artist-এর নাম)। Thumbnail-এ না।
3. EXIF/metadata-তে copyright তথ্য লেখা।
4. Right-click / drag বন্ধ, ছবির উপর স্বচ্ছ layer: সাধারণ ব্যবহারকারীকে আটকায় (বিশেষজ্ঞকে না)।
5. **Duplicate detection**: upload-এর সময় ছবির **perceptual hash** বের করে আগের সব ছবির সাথে মেলানো; মিলে গেলে admin-কে সতর্কবার্তা (কেউ অন্যের কাজ নিজের নামে দিচ্ছে কিনা)।
6. Signed / মেয়াদী URL ভিডিও ও বড় ছবির জন্য।

**আইনি/প্রক্রিয়াগত সুরক্ষা:**
1. **Artist Agreement**: sign up-এ মেনে নিতে হবে: কাজটা নিজের মৌলিক সৃষ্টি, copyright artist-এরই থাকবে, platform শুধু দেখানো/বিক্রির অনুমতি পাবে।
2. প্রতিটা artwork page-এ copyright notice ("© শিল্পীর নাম, সাল")।
3. **Copyright report ফর্ম**: যে কেউ রিপোর্ট করতে পারবে (প্রমাণসহ) → admin তদন্ত → artwork সরানো / artist suspend।
4. Original বিক্রিতে **Certificate of Authenticity** (PDF, unique নম্বর ও QR code দিয়ে site-এ যাচাই করা যায়)।
5. কেনা মানে শুধু বস্তুটার মালিকানা, পুনরুৎপাদনের অধিকার না: Terms-এ স্পষ্ট লেখা।
6. Bangladesh-এ **কপিরাইট আইন, ২০২৩** প্রযোজ্য; Terms ও Artist Agreement-এর চূড়ান্ত লেখা একজন আইনজীবীকে দিয়ে যাচাই করিয়ে নেওয়া উচিত।

---

## ৮. ছবি, ভিডিও ও ফাইল ব্যবস্থাপনা (পয়েন্ট ১১)

**Upload নিয়ম (artist):**
| ধরন | Format | সীমা | ন্যূনতম মান |
|---|---|---|---|
| ছবি | JPG, PNG, WebP | 20 MB/ছবি, ১০টা পর্যন্ত | ছোট দিক ≥ 1500px (নইলে reject) |
| ভিডিও | MP4, MOV | 300 MB, ৩ মিনিট | 720p |
| 3D | GLB / glTF | 30 MB | |
| 360° | JPG সেট | ১২–৩৬টা | |

**Processing (queue-তে, background):**
- ছবি → `thumb` (400px), `card` (800px), `large` (1600px, watermark), সব **WebP**-তে + JPG fallback; responsive `srcset`; lazy load।
- EXIF থেকে ছবি ঘোরানো ঠিক করা, তারপর GPS-সহ ব্যক্তিগত metadata মুছে ফেলা।
- **Dominant color** বের করা (রং filter-এর জন্য)।
- **Perceptual hash** (copy detection)।
- ভিডিও → FFmpeg দিয়ে H.264 MP4 (720p), poster ছবি, ছোট preview clip। ভবিষ্যতে বেশি ভিডিও হলে Bunny Stream / Cloudflare Stream।
- Upload: **chunked/resumable** (বড় ভিডিও মাঝপথে ভাঙলে আবার শুরু না), progress bar।
- Processing শেষ না হওয়া পর্যন্ত artwork review-এ যাবে না।

**Storage কাঠামো:**
```
private/  originals/{artist_id}/{artwork_id}/...      ← কখনো public না
          kyc/{artist_id}/...                          ← NID
public/   artworks/{artwork_id}/conversions/...        ← CDN দিয়ে
```
Spatie medialibrary এই কাঠামো, conversion, cleanup (artwork মুছলে ফাইলও মুছবে) নিজেই সামলায়।

---

## ৯. Design (পয়েন্ট ১০)

**দিক:** "শান্ত গ্যালারি": শিল্পকর্ম যেন মূল আকর্ষণ হয়, UI পেছনে থাকে।
- **রং:** উষ্ণ off-white পটভূমি (`#FAF7F2`), গাঢ় charcoal লেখা (`#2B2B2B`), নরম **sage green** (`#7A8B6F`) মূল accent, **terracotta** (`#C46A4A`) action বাটনে। এখনকার lime/purple-এর চেয়ে অনেক বেশি স্নিগ্ধ।
- **Font:** শিরোনামে serif (যেমন Cormorant / Playfair), লেখায় পরিষ্কার sans (Inter); বাংলায় **Hind Siliguri** / **Noto Serif Bengali**।
- প্রচুর ফাঁকা জায়গা, বড় ছবি, হালকা ছায়া, গোল কোণা কম; ধীর, নরম animation।
- **দুই ভাষা: বাংলা (default) + English**, header-এ বদলানোর বোতাম। ক্রেতা ও শিল্পী মূলত বাংলাদেশের, তাই বাংলা default; English বিদেশি ক্রেতা ও প্রবাসীদের জন্য। UI-এর লেখা অনুবাদ ফাইলে; artwork-এর শিরোনাম/বিবরণ artist দুই ভাষায় দিতে পারবে (না দিলে যেটা আছে সেটা দেখাবে)। দাম ৳-এ, সংখ্যা ভাষা অনুযায়ী (১২০০ / 1200)।
- **Brand: বর্ণবিলাস (Borno Bilash)**: logo, favicon, watermark, email ও invoice-এ এই নাম।
- Mobile-first; বেশিরভাগ ক্রেতা ফোনে।
- **Admin/Artist panel:** antd রেখে একই রং দিয়ে custom theme token; পরিষ্কার table, card-ভিত্তিক dashboard।
- **[প্রস্তাব]** কাজ শুরুর আগে home, product page আর admin dashboard-এর একটা design mockup বানিয়ে আপনাকে দেখাব, তারপর বাস্তবায়ন।
- Accessibility: যথেষ্ট contrast, keyboard navigation, alt text (artwork title + artist দিয়ে স্বয়ংক্রিয়)।

---

## ১০. আপনি যা উল্লেখ করেননি কিন্তু দরকার (পয়েন্ট ১২)

1. **Legal pages**: Terms, Privacy, Return/Refund policy, Artist Agreement, Shipping policy।
2. **SEO**: প্রতিটা artwork/artist-এর পরিষ্কার URL (`/art/{slug}`), meta tag, Open Graph (Facebook-এ share করলে সুন্দর preview), sitemap.xml, structured data (Product schema)।
3. **Notification ব্যবস্থা**: email + SMS + site-এর ভেতরে (bell icon)।
4. **Coupon/ছাড় customer-দের জন্যও** (শুধু registration না)।
5. **Shipping charge নিয়ম**: ঢাকার ভেতরে/বাইরে, ওজন/মাপ অনুযায়ী; ভাঙার ঝুঁকিপূর্ণ (sculpture) হলে বাড়তি packaging।
6. **Fraud ও নিরাপত্তা**: login/OTP rate limit, admin-এর জন্য 2FA, file upload-এ virus/type যাচাই, payment callback-এর signature যাচাই।
7. **Backup**: database আর ফাইলের দৈনিক স্বয়ংক্রিয় backup (spatie/laravel-backup)। আজকের মতো data হারানো যেন আর না ঘটে।
8. **Reports**: বিক্রি, commission, artist অনুযায়ী আয় (CSV export)।
9. **Follow artist** আর নতুন কাজের notification।
10. **Error monitoring** production-এ (যেমন Sentry)।
11. **Deployment**: VPS + Nginx + PHP-FPM + queue worker (Supervisor) + scheduler cron + SSL। XAMPP শুধু development-এর জন্য।

---

## ১১. Database design

### ১১.১ মূল সম্পর্ক (ER diagram)

```mermaid
erDiagram
    users ||--o| artist_profiles : "artist হলে"
    users ||--o{ addresses : has
    users ||--o{ orders : places
    users ||--o{ reviews : writes
    users ||--o{ wishlists : saves
    artist_profiles ||--o{ payout_methods : has
    artist_profiles ||--o{ artist_registrations : pays
    artist_profiles ||--o{ artworks : creates
    artist_profiles ||--o{ artist_transactions : ledger
    artist_profiles ||--o{ payouts : requests
    categories ||--o{ categories : "parent/child"
    categories ||--o{ artworks : contains
    artworks ||--o{ artwork_variants : "original/prints"
    artworks }o--o{ materials : uses
    artworks }o--o{ tags : "style/subject"
    artworks ||--o{ media : "ছবি/ভিডিও/3D"
    artworks ||--o{ reviews : receives
    orders ||--o{ shipments : "artist অনুযায়ী ভাগ"
    orders ||--o{ order_items : contains
    shipments ||--o{ order_items : ships
    order_items }o--|| artwork_variants : of
    orders ||--o{ payments : paid_by
    artist_registrations ||--o{ payments : paid_by
    coupons ||--o{ orders : applied
    coupons ||--o{ artist_registrations : applied
    artworks ||--o{ copyright_reports : reported
```

### ১১.২ Table তালিকা

সংক্ষেপ: `PK` = primary key, `FK` = foreign key, `enc` = encrypted, `idx` = index। সব table-এ `id` আর `created_at/updated_at` আছে ধরে নেওয়া।

**পরিচয় ও ভূমিকা**
| Table | মূল কলাম |
|---|---|
| `users` | name, email (unique), phone (unique, nullable), password, email_verified_at, phone_verified_at, avatar, status (`active`/`blocked`), locale, last_login_at |
| `roles`, `permissions`, … | spatie/laravel-permission-এর table (customer, artist, admin, moderator) |
| `artist_profiles` | user_id (FK, unique), slug (unique), display_name, bio, story, division, district, website, social_links (json), status (`draft`/`pending_payment`/`pending_review`/`approved`/`rejected`/`suspended`), rejection_reason, reviewed_by (FK users), reviewed_at, commission_rate (nullable = default হার), is_featured, rating_avg, rating_count, followers_count, agreement_accepted_at |
| `artist_verifications` | artist_profile_id, nid_number (enc), documents (media, private), status, verified_by, verified_at, note |
| `payout_methods` | artist_profile_id, type (`bkash`/`nagad`/`rocket`/`bank`), account_name, account_number (enc), bank_name, branch_name, routing_number, is_default, verified_at |
| `artist_follows` | user_id, artist_profile_id (unique pair) |

**Registration fee ও ছাড়**
| Table | মূল কলাম |
|---|---|
| `registration_plans` | name, fee (decimal), billing (`one_time`/`yearly`), is_active |
| `coupons` | code (unique), scope (`registration`/`order`), type (`percent`/`fixed`/`free`), value, max_discount, min_amount, usage_limit, used_count, per_user_limit, user_id (nullable = নির্দিষ্ট জনের জন্য), starts_at, ends_at, is_active |
| `coupon_redemptions` | coupon_id, user_id, redeemable (polymorphic: order / registration), discount_amount |
| `artist_registrations` | artist_profile_id, registration_plan_id, coupon_id, fee, discount, amount_due, status (`due`/`paid`/`waived`/`discounted`/`expired`), waived_by, waiver_note, paid_at, expires_at (এককালীন হলে null) |

**Catalogue**
| Table | মূল কলাম |
|---|---|
| `categories` | parent_id (self FK; subcategory এটাই), name, name_bn, slug, type (`2d`/`3d`/`other`), icon, sort_order, is_active |
| `materials` | name, name_bn, slug (watercolor, oil, ink, clay…) |
| `tags` | name, name_bn, slug, type (`style`/`subject`) |
| `artworks` | artist_profile_id, category_id, title, title_bn, slug (unique), description, story, year_created, kind (`painting`/`sketch`/`sculpture`/`photography`/`digital`/`craft`), surface (`paper`/`canvas`/`board`/…), width, height, depth, unit (`cm`/`inch`), weight_kg, orientation (`portrait`/`landscape`/`square`), size_class (`small`/`medium`/`large`, স্বয়ংক্রিয়), is_framed, is_fragile (কাচ/sculpture: packaging charge ও courier বাছাই), dominant_color (hex), color_family, ready_to_ship_days, status (`draft`/`processing`/`pending_review`/`changes_requested`/`approved`/`rejected`/`archived`), rejection_reason, reviewed_by, reviewed_at, published_at, perceptual_hash (idx), has_video, has_3d, rating_avg, rating_count, views_count, sold_count, copyright_notice, softDeletes |
| `artwork_variants` | artwork_id, type (`original`/`print`), label ("Original", "A3 print"), sku, price, compare_at_price, stock, edition_size, editions_sold, is_active |
| `artwork_material`, `artwork_tag` | pivot |
| `media` | spatie/laravel-medialibrary (collection: `images`, `video`, `model_3d`, `spin_360`, `certificate`) |

**Customer**
| Table | মূল কলাম |
|---|---|
| `addresses` | user_id, label, recipient_name, phone, division, district, upazila, area, address_line, postcode, is_default |
| `carts`, `cart_items` | cart: user_id বা session_id; item: artwork_variant_id, quantity, gift_wrap |
| `wishlists` | user_id, artwork_id (unique pair) |
| `reviews` | artwork_id, user_id, order_item_id (verified purchase, unique), rating (1–5), title, body, status (`pending`/`approved`/`hidden`), artist_reply, replied_at; ছবি media-তে |
| `artwork_questions` | artwork_id, user_id, question, answer, answered_at, status |

**Order ও delivery**
| Table | মূল কলাম |
|---|---|
| `orders` | number (unique, যেমন `ART-2612-00042`), user_id (nullable = guest), email, phone, status (`pending`/`processing`/`completed`/`cancelled`), payment_status, payment_method (`gateway`/`cod`), coupon_id, subtotal, discount_total, shipping_total, gift_wrap_total, grand_total, shipping_address (json snapshot), billing_address (json), note, placed_at |
| `shipments` | order_id, artist_profile_id, status (৫ নম্বর অংশের state), courier (`steadfast`/`pathao`/`manual`), consignment_id, tracking_number, declared_value, is_fragile, packaging_fee, shipping_fee, packaging photo (media), confirm_by (deadline), confirmed_at, packed_at, shipped_at, delivered_at, completed_at, cancel_reason |
| `order_items` | order_id, shipment_id, artwork_variant_id, artist_profile_id, title (snapshot), unit_price, quantity, line_total, gift_wrap_fee, commission_rate (snapshot), commission_amount, artist_earning |
| `order_status_histories` | statusable (polymorphic: order/shipment), from_status, to_status, note, changed_by |
| `returns` | order_item_id, reason, details, status (`requested`/`approved`/`rejected`/`received`/`refunded`), refund_amount, resolved_by; ছবি media-তে |
| `shipping_rates` | zone (`inside_dhaka`/`outside_dhaka`), min_weight, max_weight, fee, fragile_surcharge |

**টাকা**
| Table | মূল কলাম |
|---|---|
| `payments` | payable (polymorphic: order / artist_registration), gateway (`cod`/`manual_bkash`/`manual_nagad`/`sslcommerz`/`bkash`), transaction_id (unique), sender_number (হাতে MFS-এর জন্য), verified_by, verified_at, amount, currency (`BDT`), status (`initiated`/`success`/`failed`/`cancelled`/`refunded`), gateway_payload (json), paid_at |
| `refunds` | payment_id, return_id (nullable), amount, gateway_refund_id, status, processed_by |
| `artist_transactions` | artist_profile_id, type (`sale`/`commission`/`refund`/`payout`/`adjustment`), amount (+/−), balance_after, reference (polymorphic), available_at (escrow শেষের তারিখ), description |
| `payouts` | artist_profile_id, payout_method_id, amount, status (`requested`/`processing`/`paid`/`rejected`), external_reference (bKash/ব্যাংক txn ID), processed_by, processed_at, note |

**আস্থা ও সাধারণ**
| Table | মূল কলাম |
|---|---|
| `copyright_reports` | artwork_id, reporter_user_id (nullable), reporter_name, reporter_email, claim, evidence_url, status (`open`/`investigating`/`upheld`/`dismissed`), resolution_note, resolved_by |
| `certificates` | order_item_id, code (unique, QR-এর জন্য), issued_at |
| `settings` | key, value (json): minimum commission (১৫%), registration fee (১০০০), default locale (`bn`), merchant bKash/Nagad নম্বর, fragile packaging charge, return window, escrow দিন, gift wrap fee, COD সীমা… |
| `banners`, `pages` | CMS |
| `notifications` | Laravel-এর নিজস্ব |
| `activity_log` | spatie/laravel-activitylog |

### ১১.৩ এখনকার table থেকে রূপান্তর
| এখন | নতুন |
|---|---|
| `categories` + `sub_categories` | একটাই `categories` (parent_id দিয়ে) |
| `items` | `artworks` + `artwork_variants` (দাম ও stock variant-এ) |
| `item_stocks` | `artwork_variants.stock` |
| `authors` + `author_ratings` | `artist_profiles` (user-এর সাথে যুক্ত, rating সেখানেই) |
| `media` (Paper/Canvas…) | `artworks.surface` enum |
| `materials` | `materials` + pivot (একটা কাজে একাধিক উপকরণ) |
| `dimensions` | `artworks`-এর width/height/depth কলাম |
| `sales` | `orders` + `order_items` + `shipments` |
| `blogs` | রাখা হবে (CMS-এর অংশ, artist-রাও লিখতে পারে, ঐচ্ছিক) |

Demo seeder নতুন কাঠামো অনুযায়ী আবার লেখা হবে।

---

## ১২. কাজের ধাপ (Phase)

প্রতিটা phase শেষে চালানো যায় এমন অবস্থা, test, আর আপনার review।

| Phase | কাজ | ফলাফল |
|---|---|---|
| **0. ভিত্তি** | Laravel 12 + Inertia 2-এ upgrade; GD/intl চালু, FFmpeg install; Breeze auth; role/permission; queue; নতুন database migration ও seeder; design system (রং, font, component); backup | নতুন কাঠামোয় পুরনো সব কিছু চলছে, সুন্দর নতুন look |
| **1. Artist onboarding** | Artist sign up flow, payout তথ্য (encrypted), NID, registration fee (৳১০০০) "বকেয়া" হিসেবে লেখা + coupon/মওকুফ (payment ছাড়া), artist অনুযায়ী commission (ন্যূনতম হারের উপরে), admin artist approval, artist dashboard কাঠামো | Artist যোগ দিতে ও approve হতে পারে |
| **2. Catalogue ও media** | Artwork upload (ছবি/ভিডিও/3D/360°), processing pipeline, watermark, duplicate detection, approval queue, public artist page, product page (gallery, video, 3D viewer), সব filter ও search, SEO | Customer দেখতে ও খুঁজতে পারে |
| **3. কেনাকাটা** | Cart, wishlist, checkout, ঠিকানা, shipping rate, COD + হাতে bKash/Nagad (Transaction ID যাচাই), order split, Steadfast/Pathao (প্রথমে হাতে tracking), fragile packaging নিয়ম, artist fulfil flow, status ও notification (email/SMS), invoice | পুরো কেনা থেকে delivery পর্যন্ত |
| **4. টাকা** | Commission, ledger, escrow, payout request ও admin payout, return/refund | Artist টাকা পায়, হিসাব নির্ভুল |
| **5. আস্থা ও বাড়তি** | Review ও Q&A, copyright report, certificate of authenticity, follow artist, customer coupon, report/export, (ঐচ্ছিক) print, custom commission, দুই ভাষা | সম্পূর্ণ marketplace |
| **6. Launch প্রস্তুতি** | Legal page, performance, security review, payment gateway (SSLCommerz/bKash, merchant চুক্তি হলে), courier API স্বয়ংক্রিয় booking, production server deploy, monitoring | Live |

---

## ১৩. নেওয়া সিদ্ধান্ত (2026-12-08)

| # | বিষয় | সিদ্ধান্ত |
|---|---|---|
| ১ | Delivery | Artist নিজে পাঠাবে (marketplace মডেল)। Courier: **Pathao** (fragile ও ঢাকার ভেতরে) + **Steadfast** (সারা দেশে, সাধারণ প্যাকেট)। Packaging নির্দেশিকা, প্যাকেটের ছবি আর declared value বাধ্যতামূলক। |
| ২ | Payment | Gateway-এর কাঠামো এখনই, কিন্তু চালু হবে পরে। শুরুতে **artist registration বিনা payment-এ**; order-এ **COD + হাতে bKash/Nagad**। পরিচিতি পেলে SSLCommerz/bKash। |
| ৩ | Commission | প্রতিটা বিক্রিতে। **ন্যূনতম ১৫%** (settings-এ বদলানো যাবে), artist-এর সাথে আলোচনা করে এর উপরে আলাদা হার। |
| ৪ | Registration fee | **৳১০০০, এককালীন**; coupon দিয়ে ছাড়/ফ্রি; শুরুতে বকেয়া হিসেবে লেখা থাকবে। |
| ৫ | Laravel | **সবার আগে Laravel 12 + Inertia 2-এ upgrade** (Phase 0-এর প্রথম কাজ)। |
| ৬ | ভাষা | **বাংলা (default) + English**। |
| ৭ | Print | ব্যাখ্যা ৪.৩-এ। Database-এ জায়গা রাখা হচ্ছে, ফিচার **পরে (Phase 5, ঐচ্ছিক)**। |
| ৮ | নাম | **বর্ণবিলাস (Borno Bilash)** |
| ৯ | দামি শিল্পকর্মের delivery | দাম অনুযায়ী তিন স্তর: সাধারণ courier / courier + বীমা + OTP / বিশেষ হস্তান্তর (white-glove)। দামি জিনিসে COD নয়। বিস্তারিত ১৪ নম্বর অংশে। |
| ১০ | Platform bypass | যোগাযোগ platform-এর ভেতরে (নম্বর ঢাকা message, দাম প্রস্তাব, দেখার appointment), artist চুক্তিতে non-circumvention ধারা, দামি জিনিসে commission-এর ধাপ বা সর্বোচ্চ সীমা। বিস্তারিত ১৪ নম্বর অংশে। |

**আপনার হাতে যা থাকবে (আমি করতে পারব না):**
- FFmpeg install (ভিডিও process-এর জন্য), Phase 2-এর আগে।
- Pathao ও Steadfast-এ merchant account (API key-এর জন্য), Phase 3-এর আগে বা পরে।
- Merchant bKash/Nagad নম্বর (হাতে payment-এর জন্য)।
- পরে: trade license ও payment gateway-এর চুক্তি; Terms ও Artist Agreement আইনজীবীকে দিয়ে যাচাই; domain ও hosting।

---

## ১৪. দামি শিল্পকর্ম ও platform bypass (2026-12-08 যোগ হলো)

### ১৪.১ দামি শিল্পকর্মের delivery

সব জিনিস একভাবে পাঠানো হবে না। Artwork-এর দাম দেখে delivery-র **স্তর** নিজে থেকে ঠিক হবে। সীমাগুলো settings-এ বদলানো যাবে।

| স্তর | দাম (শুরুর হিসাব) | কীভাবে |
|---|---|---|
| সাধারণ | ৳৫০,০০০-এর নিচে | Pathao/Steadfast, declared value দিয়ে booking |
| সুরক্ষিত | ৳৫০,০০০ থেকে ৳১,৫০,০০০ | Courier-এর মূল্যবান পণ্যের সেবা + transit বীমা + delivery OTP |
| বিশেষ হস্তান্তর (white-glove) | ৳১,৫০,০০০-এর উপরে | Courier নয়; platform-এর বিশ্বস্ত প্রতিনিধি বা artist নিজে, সময় ঠিক করে হাতে হাতে |

**নিয়ম:**
- **Delivery OTP** (সুরক্ষিত ও বিশেষ স্তরে): customer SMS-এ কোড পাবেন, জিনিস খুলে দেখে তবেই কোড দেবেন। কোড ছাড়া shipment "delivered" হবে না।
- **অবস্থার রেকর্ড:** pack-এর আগে artist ছবি/ভিডিও দেবেন; হস্তান্তরে বাক্স খোলার ভিডিও আর customer-এর "ঠিক আছে" নিশ্চিতকরণ। বিবাদে এটাই প্রমাণ।
- **বীমা:** বীমা কোম্পানির transit insurance; খরচ order-এ আলাদা লাইনে। Courier-এর নিজের ক্ষতিপূরণের সীমা ওদের সাথে কথা বলে নিশ্চিত করতে হবে।
- **দামি জিনিসে COD নয়**: শুধু অগ্রিম (ব্যাংক/bKash, পরে gateway)। `order.cod_max_amount` setting আগেই আছে।
- **Escrow** আরো কড়া: customer-এর "ঠিক আছে" নিশ্চিতকরণ + return window শেষ হলে তবেই artist-এর টাকা উত্তোলনযোগ্য।
- **দেখে কেনা (ঐচ্ছিক):** customer platform থেকে artist-এর studio বা gallery-তে দেখার সময় বুক করবেন; পছন্দ হলে সেখানেই হস্তান্তর, payment platform-এ।

### ১৪.২ Platform bypass ঠেকানো

১০০% বন্ধ করা যায় না; লক্ষ্য হলো bypass কঠিন, নিয়মবিরুদ্ধ আর অলাভজনক করা।

**ক. যোগাযোগ platform-এর ভেতরে**
- Artist-এর পাতায় phone, email, ব্যক্তিগত social link দেখানো হবে না।
- **Platform-এর ভেতরে message**: phone নম্বর, email, "bKash/Nagad করুন" জাতীয় লেখা নিজে থেকে ঢেকে যাবে (`01X********`), admin-এর কাছে সতর্কবার্তা; বারবার হলে account-এ চিহ্ন।
- **দাম প্রস্তাব (Make an offer):** দর-কষাকষি platform-এর ভেতরে; artist গ্রহণ করলে সেই দামে checkout।
- **দেখার appointment** platform থেকে বুক (উপরে দেখুন)।
- প্যাকেট ও invoice-এ পাঠানোর জায়গায় "Borno Bilash"; artist-এর ব্যক্তিগত নম্বর থাকবে না।

**খ. নিয়ম (Artist Agreement)**
- **Non-circumvention ধারা:** platform থেকে পাওয়া customer-এর সাথে প্রথম যোগাযোগের পর ১২ মাস platform-এর বাইরে লেনদেন নিষেধ। ধরা পড়লে: সতর্কতা → commission জরিমানা → account স্থগিত।
- Platform-এ দেখানো জিনিস বাইরে বিক্রি হলে artist-কে "অন্যত্র বিক্রি" চিহ্ন দিতে হবে।

**গ. Platform-এ কেনা বেশি লাভজনক করা**
- Customer-এর জন্য: escrow-তে টাকার নিরাপত্তা, return/refund নিশ্চয়তা, বীমাসহ delivery, আর **QR-যুক্ত সত্যতার সার্টিফিকেট** শুধু platform-এ কেনা জিনিসে (পরে আবার বিক্রিতে কাজে লাগে)।
- Artist-এর জন্য: **দামি জিনিসে commission-এর ধাপ বা সর্বোচ্চ সীমা** (যেমন ৳১ লাখ পর্যন্ত চুক্তির হার, উপরের অংশে কম হার, অথবা প্রতি জিনিসে সর্বোচ্চ সীমা); শুধু platform-এর বিক্রিই rating, "যাচাইকৃত বিক্রি" আর search-এ উপরে আসায় গোনা হবে।

### ১৪.৩ Database-এ যা যোগ হবে (সংশ্লিষ্ট ধাপে)

| কোথায় | কী |
|---|---|
| `shipments` | delivery_tier (`standard`/`secured`/`white_glove`), handover_otp (hashed), otp_verified_at, insurance_fee, insurance_reference, customer_confirmed_at |
| `offers` | artwork_variant_id, user_id, amount, status (`pending`/`accepted`/`rejected`/`expired`), expires_at |
| `conversations`, `messages` | customer ও artist-এর কথোপকথন; message-এ body, masked_body, was_flagged |
| `viewing_appointments` | artwork_id, user_id, place, scheduled_at, status |
| `artworks` | sold_elsewhere_at |
| `settings` | delivery.secured_min_amount (৫০০০০), delivery.white_glove_min_amount (১৫০০০০), commission.tiers / commission.max_per_item, bypass.lock_months (১২) |

### ১৪.৪ কোন ধাপে

| কাজ | ধাপ |
|---|---|
| দামি জিনিসে commission-এর ধাপ/সর্বোচ্চ সীমা, চুক্তিতে non-circumvention ধারা | 1.7 |
| দাম অনুযায়ী delivery স্তর, OTP, অবস্থার রেকর্ড, বীমা, দামি জিনিসে COD বন্ধ | 3.8 |
| Platform-এর ভেতরে message (নম্বর ঢাকা), দাম প্রস্তাব, দেখার appointment | 3.9 |
| QR সার্টিফিকেট | 5.2 (আগে থেকেই আছে) |
