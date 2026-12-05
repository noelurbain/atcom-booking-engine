# Coverage batch 7: where real travelers searched and found nothing (5 Dec 2026)

Source: wp_atc_searches since 28 Nov, human=1 with a traffic source (real visitors only), results=0. 47 such searches.

## Finding: round-trip searches fail when the provider has no round-trip price
- 12 of 15 "none" results were **round-trip** searches at airports that do have providers: NAP (7: Naples city, Sorrento, Positano; Ciao Sorrento has one-way prices only), AGP (4: Málaga Este, Cádiz, Tarifa), SOF (1).
- Site-wide, 2,418 of 5,108 live one-way price cells have no round-trip price (47%). Round-trip searches there show fewer options or none.
- **Proposal (needs Noel):** when a provider has a one-way price but no round-trip price, offer round trip at 2 × one way (search + checkout). Code change in ATC_Search::raw_offers / booking price lookup.

## Zones fixed (destination just outside the drawn shape)
| Airport | Zone | Change | Missed search |
|---|---|---|---|
| TQO | Tulum Town (Centro) 1363 | box widened to 20.188–20.235 / -87.50–-87.452 | La Veleta, Tiki Tiki Tulum |
| PVR | Playa Los Muertos 560 | widened inland to -105.2255 | Romantic Zone, Calle Santa Bárbara |
| PVR | Bucerías 555 | south edge to 20.7445 | Grand Decameron Bucerías |
| LIR | Playas del Coco & Papagayo 519 | extended SW to Playa Matapalo | Riu Guanacaste |
| USM | Bophut & Fisherman's Village 1968 | redrawn 0.2 → ~15 km² box (airport outside) | — |

## New airports set up (/companies/setup, apply)
| Airport | Zones | Companies (prices) | Estimates |
|---|---|---|---|
| OGG 515 (Maui) | Kaanapali 1969, Lahaina 1970, Kapalua & Napili 1971, Wailea 1972, Kihei 1973 | CB Taxi Maui 10842 (5, SUV 59–109, no email), Maui Airport Taxi-Shuttle 10843 (5 + RT, no email), Maui Town Car 10844 (15, mauitowncar@gmail.com; XTS 219–259, Escalade 239–279, van 259–299), Maui Limo Service 10845 (9, sedan 179, SUV 229.99, Sprinter 249.99; no email) | applied |
| SKB 602 (St Kitts) | Frigate Bay 1974 (redrawn box), Basseterre 1975, South East Peninsula 1976 (redrawn box) | Kittitian Taxi & Tours 10846 (info@kittitiantaxiandtours.com; shuttle 1–4 pax USD 30 Frigate Bay, 40 SE Peninsula, +5/+10 per extra pax) | 2 |
| KBV 495 (Krabi) | Ao Nang 1977 (redrawn from 644 km² to box), Klong Muang 1978, Tubkaek 1979 (both redrawn), Krabi Town 1980 | Ticket2Attraction Krabi 10847 (platform reference: van 750 / 1,250 / 1,500 THB) — no local operator with email found yet | 3 |

## Claim invites waiting for Noel's OK
Maui Town Car (OGG), Kittitian Taxi & Tours (SKB), Smile Samui Tour and Koh Samui Tours (USM; both already got Wendy's quote request).

## Not done
- PVR interior addresses (Las Mojoneras, Casa de Campo) and Tepic airport; JED → Makkah; HRB → Vladivostok; single searches at AKL, CLQ, COK, LIM, MID, POS, QRO, TRC, TRV, ZIH, YYZ (Hamilton/Sudbury: too far).
- MGA / DOH / YUL "no_destination" (address not found).
