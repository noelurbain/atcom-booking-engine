# Coverage batch 6 — US airports (4 Dec 2026, night)

Airports with no seller before tonight: AUS 380, PHX 555, SFO 582, BWI 409, DCA 435, MDW 522.
Run through `/companies/setup` with apply. Local partner 475 estimates follow the per-company rule (one real company's price + 25%: only price, cheaper of 2, middle of 3+; platforms only where no local company shows a price). Not a median. Source data: content/coverage-batch-6/build.py.

| Airport | Zones created | Estimates applied | New companies |
|---|---|---|---|
| AUS | Downtown Austin 1933, University of Texas 1934, The Domain 1935, Round Rock 1936, Circuit of the Americas 1937 | 15 | Onyx Chauffeur 10806, ATX Limousines 10807, Austin Limousine Service 10808, Austin Prestige Limo 10809, Detailed Drivers Austin 10810 (ref) |
| PHX | Downtown Phoenix 1938, Tempe 1939, Old Town Scottsdale 1940, Camelback / Biltmore 1941, Paradise Valley 1942, North Scottsdale 1943 | 18 | Phoenix Professional Car Service 10812, Nier Transportation 10813, A Limousine Service 10814, Detailed Drivers Phoenix 10815 (ref) |
| SFO | Downtown SF 1944, Union Square 1945, Fisherman's Wharf 1946, Palo Alto 1947, San Jose 1948, Napa 1949 | 15 | SFO Black Ride 10817, iBlack Limo 10818, BlueSky Limo 10819, Detailed Drivers SF 10820 (ref); SF Black Car 10250 existing |
| BWI | Inner Harbor 1950, Fells Point 1951, Mount Vernon 1952, Towson 1953, Annapolis 1954 | 15 | BWI Chauffeur 10822, Columbia Limo Service 10823, Baltimore Car Service 10824, Detailed Drivers Baltimore 10825 (ref) |
| DCA | Downtown Washington 1955, Capitol Hill 1956, Georgetown 1957, Crystal City 1958, Bethesda 1959, Tysons 1960 | 18 | Karvaan Rides 10827, DCA Limos 10828; Singh 10585 and Detailed Drivers DC 10590 existing |
| MDW | Chicago Loop 1961, McCormick Place 1962, Oak Park 1963, Naperville 1964, Oak Lawn 1965 | 11 | Chicago Airport Black Car 10829, Skyline 10830, Prestige Lux 10831, Eminent Limo 10832 (no email), Detailed Drivers Chicago 10833 (ref); Echo 10282 existing |

## Zones to check
- Too small (point-sized): Camelback / Biltmore 0.1 km², Round Rock 0.2 km² (downtown only, should be the city), McCormick Place 0.2 km², The Domain 0.4 km².
- Large but OK: Tempe 150 km², Napa 188 km², Palo Alto 105 km², Bethesda 63 km².

## Claim invites — SENT 4 Dec ~21:50 Paris (17 sent, 0 failed, Noel approved)
ATX Limousines, Austin Limousine Service, Austin Prestige Limo, Onyx Chauffeur, Baltimore Car Service, BWI Chauffeur, DCA Limos, Karvaan Rides, Chicago Airport Black Car, Prestige Lux Limo, Skyline Chicago Limo, A Limousine Service, Nier Transportation, Phoenix Professional Car Service, BlueSky Limo, iBlack Limo, SFO Black Ride.
- Excluded: Columbia Limo Service 10823 — duplicate of Columbia Limousine Service 10586 (same email, invited today 15:29 for DCA). Merge candidates.
- BWI Chauffeur and DCA Limos are the same company (same phone/address) — two emails to one owner unless one is dropped.
- Already invited: Echo, SF Black Car, Singh (3 Dec / 4 Dec).

- Columbia Limo Service 10823 was marked invited (meta copied from 10586) so it wasn't emailed twice. BWI Chauffeur and DCA Limos both got one (no choice made).
- Estimate sources: 55 of 92 prices come from Detailed Drivers (PHX 18/18, SFO 15/15, AUS 13/15, BWI 7/15, MDW 2/11, DCA 0/18) — likely high, replace when locals send prices.

## Fixes, 4 Dec ~22:40 Paris
- Zones redrawn (PUT /zones/{id} with a /suggest shape): Round Rock 1936 → Round Rock city boundary (104 km²); The Domain 1935 → North Burnet box (17 km²); Camelback / Biltmore 1941 → Camelback East (94 km²); McCormick Place 1962 → Near South Side (5 km²).
- Columbia merged: BWI prices (8 rows) moved onto Columbia Limousine Service 10586 (now linked to BWI + DCA); duplicate 10823 set to draft; /companies/apply BWI re-run (15 estimates).
