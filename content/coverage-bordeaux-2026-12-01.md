# Bordeaux (BOD, airport 178): destinations, local companies, estimates (1 Dec 2026)

Supplements `claude/coverage-batch-log.md`. These are the first estimates set under Noel's new rule (one real company's price + 25%; see `claude/estimated-prices.md`).

## Destinations: zones and published pages
| Zone | id | Page (post id, image) |
|---|---|---|
| Bordeaux City Centre (redrawn by hand: Chartrons → Saint-Michel, Bastide edge) | 1402 | /bordeaux-airport-to-bordeaux-city-centre (9045, media 9059) |
| Bordeaux Saint-Jean Station (redrawn by hand, ~1 km²) | 1403 | /bordeaux-airport-to-bordeaux-saint-jean-station (9046, 9060) |
| Saint-Émilion | 1404 | /bordeaux-airport-to-saint-emilion (9047, 9061) |
| Arcachon | 1405 | /bordeaux-airport-to-arcachon (9048, 9062) |
| Cap Ferret (whole Lège-Cap-Ferret commune) | 1406 | /bordeaux-airport-to-cap-ferret (9049, 9063) |
| Dune du Pilat & Pyla-sur-Mer (redrawn by hand) | 1407 | /bordeaux-airport-to-dune-du-pilat-pyla-sur-mer (9050, 9064) |
| Margaux & Médoc | 1408 | /bordeaux-airport-to-margaux-medoc (9051, 9065) |

Page source: `data/bordeaux-routes.json` in the plugin repo (commit 2df8e39). The pages were created through REST and wp-cli, so no plugin deploy was needed.

## Local companies (Directory profiles, new)
Prices were converted at EUR 1.10.
| Company | id | Contact | Prices |
|---|---|---|---|
| Regis Drive | 9039 | contact@regisdrive.fr, +33 6 73 58 15 12 | 5 (sedan) |
| Réserver VTC Bordeaux | 9040 | reservation@reservervtc.fr, +33 6 62 17 17 58 | 15 (sedan, XL, van) |
| Bordeaux Transfer (Prestige Transfer) | 9041 | aladervtc@gmail.com, +33 6 20 51 23 87 | 4 (E-Class, V-Class; city and station only) |
| VTC Bordeaux Chauffeur | 9042 | contact@vtc-bordeaux-chauffeur.fr, +33 7 57 59 89 00 | 13 |
| Berline Hexagone | 9043 | contact@berline-hexagone.fr, +33 7 69 59 65 00 | 0 (publishes prices from the city centre only) |
| Pyla VTC | 9044 | phone only, +33 6 98 07 68 78 | 0 |

Already on file: MS Private Cars (1037, joined, sells with its own "Gironde" zone) and Vtc bordeaux gironde (1105, signing up).

## Estimates
- `/companies/apply` set 20 cells.
- Examples:
  - City centre sedan: Réserver VTC USD 47.30, the middle of 3.
  - Saint-Émilion sedan: Regis Drive USD 132, the middle of 3.
  - Margaux sedan: VTC Bordeaux Chauffeur USD 77, its only price.
- **Pyla has no estimate.** None of the companies publishes an airport price to Pyla. Travelers can still book there if MS Private Cars' Gironde zone covers it.

## Claim invites
5 sent on 1 Dec 2026 at 18:02 Paris time, with Noel's OK, 0 failed: Regis Drive, Réserver VTC, Bordeaux Transfer, VTC Bordeaux Chauffeur, Berline Hexagone. Pyla VTC has no email.

## 2 Dec 2026: who sells at BOD, and the follow-up emails
| Provider | Status | Vehicles | Prices |
|---|---|---|---|
| Local partner (estimates, 475) | live | Standard Sedan, Executive Sedan, Standard SUV, Minivan | City Centre 60, Saint-Jean 62, Médoc 97, Saint-Émilion 157, Arcachon 165, Cap Ferret 179 (USD, one way, from). No Pyla |
| MS Private Cars (party 258, Samuel Melis) | live, agreement accepted 1 Dec | Standard SUV (Tesla Model Y; fleet 3) | Gironde zone 1351: USD 100 one way (provider gets 75), no round trip |
| AZR VTC Bordeaux (party 310, Volkan Odabas) | live, documents approved 2 Dec | Exec Sedan, Std Sedan, Minivan (sign-up: Vito, V-Class, sedan, Maserati) | **No zones or prices. Agreement NOT accepted** |
| Cruzugarte (462) | pending, draft | Exec Sedan, Minivan | Zone "Bordeaux" 619, no prices |

- Emails sent 2 Dec ~09:57 Paris, in French, signed Noel, from hello@:
  - **MS Private Cars:** asked them to confirm their USD 100 (75 for them) covers every destination (we listed all 7). Asked for per-destination and round-trip rates if they have them, and photos of the vehicle.
  - **AZR VTC:** told them their documents are approved and listed the 7 destinations. Asked for a rate per destination and vehicle (add them in /portal/ or send them and we enter them), asked them to accept the partner agreement, and asked for vehicle photos.
- **Booking page 443 "from" price fixed** (2 Dec). It said "from USD 2.50": the old-site meta had `from` 2.5 and teaser "France 2.5". Now `from` = 60 and the teasers are City Centre 60, Margaux & Médoc 97, Saint-Émilion 157, Arcachon 165. Checked live.
- Other low "from" values seen (not changed): Cairo 13, Hurghada 13, Bali 6.43.

## 4 Dec 2026, ~21:55 Paris: status and follow-ups (Noel: "Do them")
- No reply from any Bordeaux company since 1–2 Dec (hello@ inbox).
- **MS Private Cars (258):** still one price (Gironde, Standard SUV USD 100 / 75 net), last login 1 Dec. Follow-up sent in the 2 Dec thread: per-destination net rates (long trips likely underpriced at 75) + photos.
- **AZR VTC (310):** documents approved, 3 services live in zone 445, **no prices, agreement not accepted**, last login 2 Dec 07:19. Reminder sent in the 2 Dec thread: accept agreement, send net rates by reply.
- **VTC Bordeaux Chauffeur signed up as VTCBORDEAUX (party 1257)** on 1 Dec 11:24, agreement accepted, no vehicles/prices/documents. New email to contact@vtc-bordeaux-chauffeur.fr offering to enter their published prices as their net (EUR, one way): sedan city 45, Saint-Jean 50, Médoc 70, Saint-Émilion 101, Arcachon 116, Cap Ferret 118; business city 50, Saint-Émilion 114, Arcachon 130; van city 70, Saint-Jean 70, Saint-Émilion 126, Arcachon 145. If they say yes: add services + prices to 1257, then they still need to upload VTC card, registry and insurance.
- Vtc bordeaux gironde (291): pending since 10 Nov, nothing added.
- Cruzugarte (462): email mkt@cancuntransportations.com, looks like Noel's test account, not a real Bordeaux provider.
- Next: one follow-up to Regis Drive, Réserver VTC, Bordeaux Transfer, Berline Hexagone next week.
