# WhatsApp Inbox চালু করার ধাপ

স্ক্রিনের বোতাম বা মেনুর নাম Meta মাঝে মাঝে বদলায়। না মিললে তাদের "WhatsApp Cloud API — Get started" পাতা দেখুন।

## ১. সার্ভার

1. কোড মার্জ করার পর: `docker compose up -d --build` (app আর queue দুটোই নতুন হবে; migration নিজে চলে)।
2. PC যেন ঘুমিয়ে না যায়। PC বন্ধ থাকলে মেসেজ আসবে না।

## ২. Meta

1. business.facebook.com-এ Business account খুলুন।
2. developers.facebook.com-এ নতুন app (type: Business) বানিয়ে **WhatsApp** product যোগ করুন।
3. **নতুন নম্বর** যোগ করুন। নম্বরটা কোনো WhatsApp অ্যাপে রেজিস্টার করা থাকলে হবে না। SMS বা কল দিয়ে verify করুন।
4. Business settings → System users থেকে একটা system user বানান, app আর WhatsApp account দুটোতেই access দিন, তারপর permanent token নিন: `whatsapp_business_messaging`, `whatsapp_business_management`।
5. WhatsApp Manager-এ payment method যোগ করুন (template মেসেজের জন্য)।

## ৩. ScoopySheet

1. Business Settings → Integrations → **WhatsApp Cloud API** কার্ডে পাঁচটা ঘর পূরণ করুন, Enabled টিক দিন, Save।
   - Access token, Phone number ID, WhatsApp Business account ID, App secret (App settings → Basic)
   - Verify token: নিজের বানানো লম্বা যেকোনো লেখা
2. **Test connection** চাপুন। নম্বরটা দেখালে ঠিক আছে।

## ৪. Webhook

1. Meta app → WhatsApp → Configuration: Callback URL `https://vamiro.shop/api/webhooks/whatsapp`, Verify token হুবহু ওপরেরটা।
2. **messages** field subscribe করুন।
3. App-কে **Live** করুন (privacy policy-র একটা URL লাগবে)।

## ৫. Staff

Settings → Roles থেকে যাদের দরকার তাদের role-এ **Read and reply to customer messages** দিন।

## ৬. মোবাইল notification

1. console.firebase.google.com-এ project বানিয়ে Android app যোগ করুন, package: `com.vamiro.mobile`।
2. `google-services.json` নামিয়ে `mobile/android/app/` ফোল্ডারে রাখুন।
3. Firebase service account key (FCM V1) Expo-তে দিন: `eas credentials` → Android → Push Notifications।
4. নতুন release build বানিয়ে ফোনে দিন।

Notification-এ sender-এর নাম আর মেসেজের প্রথম ১০০ অক্ষর Expo ও Google-এর server হয়ে যায়।

## ৭. পরীক্ষা

- [ ] অন্য ফোন থেকে নতুন নম্বরে মেসেজ দিন, Inbox-এ আসে
- [ ] Reply দিন, ওই ফোনে পৌঁছায় আর ✓✓ দেখায়
- [ ] ছবি আর PDF দুই দিকেই যায়
- [ ] মোবাইলে notification আসে, চাপলে সেই chat খোলে
