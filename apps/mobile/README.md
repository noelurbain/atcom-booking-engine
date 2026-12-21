# Airport Transportation app (iOS and Android)

One Expo (React Native, SDK 54) app for iPhone and Android, on the Airport Transportation API
(`/wp-json/atc/api/v1`, see `claude/api-and-apps-plan.md` in the AT project).

After sign-in the app goes to the right home screen for who you are (`GET /me` → `role`):

- **Travelers**: sign in or create an account with a 6-digit code sent by email (`POST /auth/traveler-code`, then
  `POST /auth/traveler {email, code}` → a key of kind `traveler`). The My bookings email link also signs them in
  (`{t}`). They see their bookings, save their details (`/traveler/me`) and the people who travel with them
  (`/traveler/people`), and can delete the account in the app. "Book a transfer" opens the website in a window inside the app (`expo-web-browser`), signed in
  (`POST /traveler/web-link`, works once for 2 minutes), where checkout is filled in.
- **Transport companies** (provider staff): sign in with the portal email and password (`POST /auth/login`);
  see rides to confirm, the next 24 hours and upcoming rides; confirm, assign driver and vehicle, finish a ride
  with the traveler's code, report a no-show.
- **Drivers**: the company invites them (portal → Drivers → "Invite to the app", or `POST /drivers/{id}/invite`).
  The driver gets an email with a sign-in link (works once, for 7 days):
  `https://airporttransportation.com/driver-app/?c=…`. That page opens the app (`airporttransportation://driver?c=…`)
  or shows the code to paste under "I'm a driver". The app trades the code for a driver key (`POST /auth/driver-link`).
  Drivers see only the rides assigned to them (today, upcoming, past) with time, flight, pickup, drop-off,
  passengers, the traveler's name and phone, and the meeting point. They can mark "On my way" and "I'm here"
  (the traveler gets a notification), finish the ride with the traveler's code, or report a no-show with a note.
  No prices or payouts.

## Push notifications
`src/push.js`, with `expo-notifications`. After sign-in the app asks permission, gets the Expo push token and
sends it with `POST /push/register {token, platform}` (version 1.0 travelers send `t`). Sign-out sends
`POST /push/unregister {token}`. Tapping a notification opens the ride (company, driver) or the booking (traveler).

The server sends through Expo's push service (`https://exp.host/--/api/v2/push/send`), at the same moments as the
emails and browser alerts:

| Who | When |
| --- | --- |
| Company | new booking to confirm, booking changed, cancelled, moved to another provider, "please confirm" reminder, message from our team, day-before reminder |
| Driver | ride assigned to them, ride taken off them, day-before reminder |
| Traveler | booking confirmed, driver assigned (name and vehicle), driver on the way / here, day-before reminder |

Phones that uninstall the app are removed on the next send (`DeviceNotRegistered`).

Before push works on real phones (once per project):
1. `npx eas init` adds `extra.eas.projectId` to `app.json` (the push token needs it).
2. iOS: `eas credentials` makes the APNs key (Apple Developer account).
3. Android: a Firebase project for `com.airporttransportation.app`; upload its FCM V1 service-account key with
   `eas credentials`, and add `google-services.json` (`android.googleServicesFile` in `app.json`).
4. If "enhanced push security" is turned on in Expo, put the access token in `wp-config.php` as
   `define( 'ATC_EXPO_ACCESS_TOKEN', '…' );`. Without it nothing else is needed on the server.

Push does not work in the iOS simulator or the web build. Test on a real phone, best with a development build
(`eas build --profile development`).

## Run it
```
cd apps/mobile
npm install
npx expo start        # scan the QR code with Expo Go on a phone
```

## Publish
Needs an Apple Developer account (USD 99/year) and a Google Play developer account (USD 25 once). Then:
```
npm install -g eas-cli
eas build --platform all
eas submit
```
For email links to open the app, the site must serve `/.well-known/apple-app-site-association` (paths
`/my-bookings/*` and `/driver-app/*`) and `/.well-known/assetlinks.json` (added once the app IDs exist).

Not part of the WordPress plugin zip.
