# Airport Transportation app (iOS and Android)

One Expo (React Native) app for iPhone and Android, on the Airport Transportation API
(`/wp-json/atc/api/v1`, see `claude/api-and-apps-plan.md` in the AT project).

- **Travelers**: type the email they booked with, open the link we email them (it opens the app, or paste it),
  see every booking and open its details page.
- **Transport companies** (provider staff): sign in with the portal email and password; see rides to confirm,
  the next 24 hours and upcoming rides; confirm, assign driver and vehicle, finish a ride with the traveler's code, report a no-show.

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
For email links to open the app, the site must serve `/.well-known/apple-app-site-association` and
`/.well-known/assetlinks.json` (added once the app IDs exist).

Not part of the WordPress plugin zip.
