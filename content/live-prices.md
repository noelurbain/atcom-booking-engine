# Live prices in blog posts (4 Dec 2026, plugin 0.85.1)

**Shortcode:** `[atc_price iata="SJD" zone="Cabo San Lucas" vehicle="minivan" dir="one_way"]USD 83[/atc_price]`
- Prints today's lowest traveler price for that airport + zone (several zones with `|`, lowest wins) + vehicle (slug like `premium-suv`, or group `sedan`, `suv`, `minivan`, `minibus`, `any`), one way or round trip.
- Priced exactly like the search: at the middle of the zone, a provider's own zone there wins for that provider; otherwise the first shared zone it prices (this zone, then overlapping ones, smallest first). Live providers and live services only.
- If no live price is found, it prints the text inside (the old price), so nothing ever shows empty.
- Cached 1 hour per airport; any price save in Control or the portal clears the cache (option `atc_lp_ver`; bump it by hand with `wp option update atc_lp_ver <n>`). Pages cached by the Rocket CDN update when the CDN cache expires or is purged.

**Converter:** `POST /atc/v1/control/blog/live-prices {posts:{id:"CUN" | "JFK,LGA,EWR"}, apply:bool, allow_changes:["PUJ"]}` (admins). Finds "USD N" in tables (zone from the first cell, vehicle and direction from the column header) and in sentences (zone and vehicle from the same clause; a FAQ answer uses its question). Leaves alone: taxi/bus/train/ticket/fare sentences, places it can't tie to one zone, and any price that differs from today's live price unless the airport is in `allow_changes` (single-airport posts only).

**Run on 4 Dec:** 119 rewritten posts (batches 1–12). 904 prices now live in 97 posts (CUN 231, PUJ 184, MIA 137, SJD 130, PVR 91, others smaller). 816 left as text (taxi/bus fares, ranges, places with no zone, multi-airport comparisons).

**Correction (4 Dec, 20:10 Paris):** the first dry run reported Punta Cana prices "up" (Bávaro 50/60 etc.) and blamed Link transfer's zones. Both were wrong: the 1-hour cache still held the first, name-only version of the price map. Link's own zones are at La Romana (LRM) and Santo Domingo (SDQ), not PUJ. After clearing the cache, Bávaro and Cap Cana show USD 35/40 again, as the search does. Nothing to fix with Link transfer.

To add more posts later: run the converter with the post id and its airport code(s), dry run first.
