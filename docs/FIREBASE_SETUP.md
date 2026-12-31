# Firebase push notifications

Without these steps everything works except push.

1. In the [Firebase console](https://console.firebase.google.com) create a project, one for test and one for production.
2. Add an **Android app** with package `com.msplgroup.mspl_hrms`. Download `google-services.json` to `mobile/android/app/`.
3. Add an **iOS app** with bundle ID `com.msplgroup.msplHrms` (check the ID in Xcode after running the bootstrap). Download `GoogleService-Info.plist` and add it to the Runner target in Xcode.
4. Apple Developer account > Keys: create an **APNs key** (.p8). Upload it under Project settings > Cloud Messaging.
5. Project settings > Service accounts > **Generate new private key**. Copy that JSON to the server, for example `/etc/mspl-hrms/firebase.json`, readable only by the application user. Set `FCM_CREDENTIALS=/etc/mspl-hrms/firebase.json`, then run `php artisan optimize && php artisan horizon:terminate`.

The file from step 5 can send messages to every phone. It belongs only on the server, never in the repository or the app. The files from steps 2 and 3 are not secret, but are also kept out of the repository because they differ per environment.

## Check it

Sign in on a real phone, allow notifications, then have someone send you a leave request. If nothing arrives: Delivery attempts in the web application shows Firebase's answer. `UNREGISTERED` removes the phone's token automatically; the app registers again when it is next opened.

Messages contain a short title, a link and a category. They never contain salary, medical, bank or disciplinary details.
