"""Blog batch 12 (4 Dec 2026): Los Cabos and Puerto Vallarta guides.
Live SJD prices (4 Dec 2026, after the new La Misión rates), one way per vehicle, Minivan (up to 6) / Premium SUV (up to 6):
San José del Cabo and Puerto Los Cabos 72/72, Tourist Corridor 76/83, Cabo San Lucas 83/89, Pacific Side 89/96, Diamante & Quivira 96/103,
Costa Palma and East Cape (Los Barriles, Buena Vista, La Ribera) 178/185, Todos Santos and El Pescadero 192/199, La Paz 308/308. Minibus (up to 14) from 124.
Live PVR prices, Standard Sedan / Minivan: Marina Vallarta, Hotel Zone, Old Town 67/126; Los Muertos and Nuevo Vallarta 80/144; Conchas Chinas 87/156;
La Cruz 114; Bucerías 134/212; Mismaloya & Boca de Tomatlán 140/205; Punta Mita 167/212; Sayulita and San Pancho 194/258; San Sebastián del Oeste 200.
Merges: 1573 -> 1570, 1616 -> 1615, 1620 -> 1619."""
import json, os, re, sys
H = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.join(H, '..', 'blog-batch-7'))
from common import *


def B(slug, text): return "<a href='/blog/" + slug + "/'>" + text + "</a>"
def BP(pid, text): return "<a href='{{P:%d}}'>%s</a>" % (pid, text)
def glance(rows): return '<table><tbody>' + ''.join('<tr><th scope="row">' + a + '</th><td>' + b + '</td></tr>' for a, b in rows) + '</tbody></table>'


P = []
SJD = lnk('cabo-airport-transportation', 'Cabo Airport Transportation')
PVR = lnk('puerto-vallarta-airport-transportation', 'Puerto Vallarta Airport Transportation')
C = {
    'airport': BP(1645, 'the Los Cabos Airport transportation guide'),
    'guide': B('los-cabos-travel-guide-2025-everything-you-need-to-know-before-you-go', 'Los Cabos travel guide'),
    'season': B('whats-the-best-season-to-visit-los-cabos', 'the best time to visit Los Cabos'),
    'trips': B('day-trips-from-los-cabos', 'day trips from Los Cabos'),
    'night': B('flavors-that-seduce-nightlife-in-los-cabos', 'Los Cabos nightlife'),
    'food': B('top-5-best-restaurants-in-los-cabos', 'where to eat in Los Cabos'),
    'todo': B('discover-los-cabos-5-essential-plans-in-los-cabos', 'things to do in Los Cabos'),
}
V = {
    'beaches': B('beach-paradise-the-best-beaches-you-must-visit-in-puerto-vallarta', 'the best beaches in Puerto Vallarta'),
    'food': B('flavors-that-captivate-top-6-must-try-restaurants-in-puerto-vallarta', 'where to eat in Puerto Vallarta'),
    'season': B('what-to-do-in-puerto-vallarta-by-season-a-complete-guide', 'Puerto Vallarta by season'),
    'guide': B('8-reasons-to-visit-puerto-vallarta', 'Puerto Vallarta travel guide'),
}


def upd(page):
    return p('<em>Updated December 2026. Facts were checked on the sources listed at the end, and our transfer prices are the live prices on our ' + page + ' page on 4 December 2026. Hours, fees and rules change, so check before you go.</em>')


# ------------------------------------------------------------------ shared Los Cabos blocks
C_PRICES = h2('Private transfers from Los Cabos Airport (SJD)') + tbl(['Destination', 'Minivan (up to 6)', 'Premium SUV (up to 6)'], [
    ['San José del Cabo, Puerto Los Cabos', 'USD 72', 'USD 72'], ['Tourist Corridor (Palmilla, Chileno, Santa María)', 'USD 76', 'USD 83'],
    ['Cabo San Lucas, Médano Beach', 'USD 83', 'USD 89'], ['Pacific Side (Pedregal, Cabo Pacific hotels)', 'USD 89', 'USD 96'],
    ['Diamante and Quivira', 'USD 96', 'USD 103'], ['Costa Palma, Los Barriles, Buena Vista, La Ribera', 'USD 178', 'USD 185'],
    ['Todos Santos, El Pescadero', 'USD 192', 'USD 199'], ['La Paz', 'USD 308', 'USD 308']]) + \
    p('Per vehicle, one way, taxes included, with flight tracking and no waiting-time limit when your flight is late. A Minibus for up to 14 starts at USD 124. Round trips cost twice the one-way price. See your exact hotel on our ' + SJD + ' page, and read ' + C['airport'] + '.')
C_ARRIVE = h2('Arriving at Los Cabos Airport, step by step') + ol([
    'Clear immigration and collect your bags, then press the customs button and walk through.',
    'After customs you pass a hall of desks selling tours, timeshares and transport, often called the "shark tank". You don\'t need to stop; keep walking to the exit.',
    '<strong>Private transfer:</strong> your driver waits outside the terminal with a sign showing your name and has tracked your flight.',
    '<strong>Taxis and shuttles:</strong> airport taxis and shared vans sell tickets inside and leave from the same exit; Uber can\'t pick up at the terminal curb.'])
C_FAMILY = h2('What the airport ride costs for a family of four') + p('Two adults, two children and their suitcases fit in one minivan: USD 72 to San José del Cabo, USD 83 to Cabo San Lucas or USD 192 to Todos Santos, per vehicle and one way, so the price stays the same however many of you there are. Book child seats when you book; taxis rarely carry them.')
C_BACK = h2('Going back to the airport') + p('Book the return ride with your arrival. For an international flight, leave San José del Cabo about 2½ hours before departure, Cabo San Lucas or the Pacific side about 3 hours, and Todos Santos about 3½ to 4 hours. The airport sits north of San José del Cabo, about 15 minutes from it and 45 minutes from Cabo San Lucas.')
C_SEASON = h2('When to go') + p('December to April is dry and mild, with daytime highs around 25 °C (77–80 °F) and whale season; it is also the busiest and most expensive time, especially at Christmas, New Year, spring break and Easter. May and June are hot and dry with fewer people. July to September is very hot and humid, with storms and the Pacific hurricane season (riskiest in September). See ' + C['season'] + '.')

# ------------------------------------------------------------------ shared Puerto Vallarta blocks
V_PRICES = h2('Private transfers from Puerto Vallarta Airport (PVR)') + tbl(['Destination', 'Standard sedan (up to 3)', 'Minivan (up to 8)'], [
    ['Marina Vallarta, Hotel Zone, Old Town', 'USD 67', 'USD 126'], ['Zona Romántica / Playa Los Muertos', 'USD 80', 'USD 144'],
    ['Nuevo Vallarta', 'USD 80', 'USD 144'], ['Conchas Chinas', 'USD 87', 'USD 156'], ['Bucerías', 'USD 134', 'USD 212'],
    ['Mismaloya and Boca de Tomatlán', 'USD 140', 'USD 205'], ['Punta Mita', 'USD 167', 'USD 212'], ['Sayulita and San Pancho', 'USD 194', 'USD 258']]) + \
    p('Per vehicle, one way, taxes included, with flight tracking and free cancellation up to 24 hours before pickup. La Cruz de Huanacaxtle starts at USD 114 and San Sebastián del Oeste at USD 200. See your exact hotel on our ' + PVR + ' page.')
V_ARRIVE = h2('Arriving at Puerto Vallarta Airport, step by step') + ol([
    'Clear immigration and collect your bags, then go through customs.',
    'Past customs you walk through a hall of desks selling tours, timeshares and rides. You don\'t need to stop; keep going to the exit.',
    '<strong>Private transfer:</strong> your driver waits outside with a sign showing your name and has tracked your flight.',
    '<strong>Taxis:</strong> official airport taxis sell tickets inside the terminal; cheaper city taxis and Uber pick up across the highway, reached by the pedestrian bridge.'])
V_FAMILY = h2('What the airport ride costs for a family of four') + p('Two adults, two children and four suitcases fit in one minivan: USD 126 to the Hotel Zone or Old Town, USD 144 to Nuevo Vallarta or USD 258 to Sayulita, per vehicle and one way. A sedan for up to 3 starts at USD 67. Book child seats when you book; taxis rarely carry them.')
V_BACK = h2('Going back to the airport') + p('Book the return with your arrival. For an international flight, leave Marina Vallarta or the Hotel Zone about 2½ hours before departure, the Zona Romántica or Nuevo Vallarta about 3 hours, and Punta Mita or Sayulita about 3½ hours. The airport is just north of Marina Vallarta, about 10 minutes from the Hotel Zone and 25 to 30 minutes from the Zona Romántica.')
V_SEASON = h2('When to go') + p('December to April is dry and warm, with humpback whales in Banderas Bay (peaking in February) and the highest prices; March spring break is the busiest stretch. May and June are hot with deals, except during Pride in late May. July to October is hot, humid and rainy, with the Pacific hurricane season; September and October are the quietest and cheapest. See ' + V['season'] + '.')


def post(pid, att, title, excerpt, quick, rows, body, faqs, sources, image, inline, place='C'):
    if place == 'C':
        tail = C_PRICES + C_FAMILY + C_ARRIVE + LATE + C_BACK
        page = 'Cabo Airport Transportation'
    else:
        tail = V_PRICES + V_FAMILY + V_ARRIVE + LATE + V_BACK
        page = 'Puerto Vallarta Airport Transportation'
    c = p('<strong>Quick answer:</strong> ' + quick) + upd(page) + h2('At a glance') + glance(rows) + FIG + body + tail
    c += faq(title.split(':')[0], faqs) + src(sources)
    P.append(dict(id=pid, old_att=att, title=title, excerpt=excerpt, image=image, inline=inline, content=c))


S_LP_TIME = ('Lonely Planet: Best time to visit Los Cabos', 'https://www.lonelyplanet.com/articles/best-time-to-visit-los-cabos')
S_WHALE = ('The Cabo Sun: Los Cabos whale season 2026–2027 rules and dates', 'https://thecabosun.com/los-cabos-whale-season-booking-rules-and-dates-tourists-need-to-know-as-2026-2027-season-approaches/')
S_MTL_TRIPS = ('Mexico Travel & Leisure: Day trips from Los Cabos 2026', 'https://www.mexicotravelandleisure.com/blog/day-trips-from-los-cabos/')
S_LP_TRIPS = ('Lonely Planet: Best day trips from Los Cabos', 'https://www.lonelyplanet.com/articles/best-day-trips-from-los-cabos')
S_MTL_NIGHT = ('Mexico Travel & Leisure: Los Cabos nightlife 2026', 'https://www.mexicotravelandleisure.com/blog/los-cabos-nightlife/')
S_MICH = ('Visit Los Cabos: MICHELIN Guide restaurants 2026', 'https://www.visitloscabos.travel/restaurants/michelin-guide/michelin-restaurants/')
S_MICH_ART = ('MICHELIN Guide: Los Cabos', 'https://guide.michelin.com/us/en/article/travel/the-michelin-guide-to-los-cabo-mexico')
S_LP_CSL = ('Lonely Planet: Top things to do in Cabo San Lucas', 'https://www.lonelyplanet.com/articles/top-things-to-do-in-cabo-san-lucas')
S_LP_PV = ('Lonely Planet: Best time to visit Puerto Vallarta', 'https://www.lonelyplanet.com/articles/best-time-to-visit-puerto-vallarta')
S_HC_PV = ('Hotels.com: Best beaches in Puerto Vallarta', 'https://www.hotels.com/go/mexico/mx-best-beaches-puerto-vallarta')
S_MTL_PV = ('Mexico Travel & Leisure: Best restaurants in Puerto Vallarta 2026', 'https://www.mexicotravelandleisure.com/blog/best-restaurants-puerto-vallarta/')

# ================================================================== LOS CABOS
# ------------------------------------------------------------------ 1570 Travel guide (1573 merged in)
post(1570, 6207, 'Los Cabos Travel Guide 2026: What to Know Before You Go',
     'Los Cabos travel guide for 2026: San José del Cabo vs Cabo San Lucas, the Corridor, swimmable beaches, whale season, money, safety and getting from SJD airport.',
     'Los Cabos is two towns at the tip of Baja California Sur joined by a 30 km coastal "Tourist Corridor" of resorts and golf courses: lively Cabo San Lucas with the marina, the Arch and the nightlife, and quieter, older San José del Cabo with galleries and a Thursday art walk. The dry season runs from December to April, which is also whale season. Fly into Los Cabos International Airport (SJD), north of San José; a private transfer starts at USD 72 to San José and USD 83 to Cabo San Lucas.',
     [('Airport', 'Los Cabos International (SJD), north of San José del Cabo'), ('Towns', 'Cabo San Lucas (lively), San José del Cabo (calm)'), ('Best weather', 'December to April'), ('Whale season', '15 Dec 2026 – 15 Apr 2027'), ('Currency', 'Mexican peso; US dollars widely accepted'), ('From SJD', 'San José USD 72, Cabo San Lucas USD 83')],
     h2('Why go to Los Cabos') + p('Los Cabos packs desert mountains, the Sea of Cortés and the open Pacific into a small area: you can snorkel a reef in the morning, see whales from a boat in the afternoon (in season) and eat at a MICHELIN-listed restaurant at night. Flights are short from much of the US and Canada, the weather is dry most of the year, and the area mixes big resorts with real Mexican towns. Within a day\'s drive are Todos Santos, the reef at Cabo Pulmo and La Paz; see ' + C['trips'] + '.') +
     h2('The areas, and which one suits you') + ul([
         '<strong>Cabo San Lucas</strong>: the marina, boat trips to the Arch, Médano Beach (one of the few safe swimming beaches) and most of the bars and clubs. Best if you want things happening.',
         '<strong>San José del Cabo</strong>: a colonial-style center with a mission church, galleries, restaurants and the Thursday Art Walk (roughly November to June). Best for a calmer stay close to the airport.',
         '<strong>The Tourist Corridor</strong>: resorts between the two towns, with Chileno and Santa María bays for snorkeling. Best for resort stays and golf.',
         '<strong>Pacific Side</strong> (Pedregal, Diamante, Quivira): big views and big waves; most beaches here are not for swimming.',
         '<strong>East Cape and Todos Santos</strong>: small towns, surf, kitesurfing and a slower pace, 1 to 1½ hours away.']) +
     h2('Beaches: where you can and can\'t swim') + p('Many Los Cabos beaches have strong currents and shore breaks, especially on the Pacific side, and red flags mean no swimming. The most reliable swimming and snorkeling beaches are Médano in Cabo San Lucas and Chileno and Santa María bays on the Corridor. Lovers Beach by the Arch is reached by water taxi; swim only on its Sea of Cortés side.') +
     h2('Money, tipping and costs') + ul(['The peso is the currency; US dollars are widely accepted, but you usually get a better price paying in pesos.', 'Cards work in most hotels and restaurants; carry cash for taxis, tips and small stands.', 'Tip 10–15% in restaurants and a few dollars for drivers, guides and housekeeping.', 'Los Cabos is one of the pricier places in Mexico; resort-area meals cost close to US prices.']) +
     h2('Safety and practical tips') + ul(['The tourist areas are generally calm; use normal city sense at night and keep valuables out of sight.', 'Use authorised taxis or pre-booked rides; Uber works in town but can\'t pick up at the airport curb.', 'Drink bottled or purified water.', 'Sun is strong all year: reef-safe sunscreen, a hat and water.', 'Respect flags on the beach; the Pacific is dangerous for swimming.']) +
     h2('How many days?') + p('Four or five days covers a boat trip to the Arch, a snorkel day at Chileno or Santa María, an evening in San José and a day trip to Todos Santos. With a week you can add Cabo Pulmo or La Paz and a whale-watching trip in season. See ' + C['todo'] + ', ' + C['food'] + ' and ' + C['night'] + '.') + C_SEASON,
     [('Is Los Cabos the same as Cabo San Lucas?', 'Los Cabos is the whole area; Cabo San Lucas and San José del Cabo are its two towns.'), ('Which airport do I fly into?', 'Los Cabos International Airport (SJD), north of San José del Cabo.'), ('Where can I swim in Los Cabos?', 'Médano Beach, Chileno Bay and Santa María Bay are the most reliable.'), ('Do I need pesos?', 'Dollars are accepted, but pesos usually get you a better price.'), ('When is whale season in Los Cabos?', 'From 15 December 2026 to 15 April 2027, peaking from late January through February.'), ('How much is a private transfer from SJD to Cabo San Lucas?', 'From USD 83 per minivan, one way, with Airport Transportation (December 2026).')],
     [S_LP_TIME, S_WHALE, S_LP_CSL, S_MTL_TRIPS],
     img('los-cabos-travel-guide', 'El Arco rock arch at Land\'s End, Cabo San Lucas', 'Photorealistic wide photo of the rock arch at Land\'s End in Cabo San Lucas, Mexico, turquoise sea, rugged granite cliffs, a few small boats far away, clear morning light, no text, no logos.'),
     img('los-cabos-travel-guide-2026', 'Los Cabos travel guide'))

# ------------------------------------------------------------------ 1572 Best season
post(1572, 6217, 'Best Time to Visit Los Cabos: Weather, Whales, Prices',
     'Best time to visit Los Cabos: dry, mild December to April for whales, May and June for deals, the hurricane season, and the weather month by month.',
     'The best time to visit Los Cabos is December to April: dry, mild (around 25 °C / 77–80 °F by day) and whale season, but also the busiest and most expensive. For lower prices, go in May, June or November, when it is warm and mostly dry. July to September is very hot and humid, with storms; September is the wettest month and carries the highest hurricane risk.',
     [('Best weather', 'December to April'), ('Whale watching', '15 Dec – 15 Apr (peak late Jan–Feb)'), ('Best value', 'May, June, November'), ('Hottest', 'July–September (34 °C / 90s °F)'), ('Hurricane risk', 'Highest in September'), ('Busiest weeks', 'Christmas, New Year, spring break, Easter')],
     h2('Season by season') + ul([
         '<strong>December to April, high season.</strong> The mildest, driest months, with less than about 4 cm (1½ in) of rain across the five months. Whale season runs from 15 December 2026 to 15 April 2027; hotel prices peak at Christmas, New Year, spring break and Semana Santa.',
         '<strong>May and June, late spring.</strong> Highs in the upper 80s °F (about 31 °C), little rain and sea temperatures in the mid-70s °F (24 °C). Crowds and prices drop after spring break. Surf season on the Pacific side starts.',
         '<strong>July to September, summer.</strong> Highs into the 90s °F (34 °C) with heavy humidity and storms. The cheapest hotels and flights of the year; good for fishing. Direct hurricane hits are rare, but watch the forecast and keep plans flexible.',
         '<strong>October and November, autumn.</strong> Storms taper off in October; November is dry again with warm days and cooler nights. Some of the best value outside summer, until prices climb for Thanksgiving.']) +
     h2('Month by month') + tbl(['Month', 'What to expect'], [
         ['January', 'Coolest month; whales; busy the first week after New Year'], ['February', 'Peak whale season, sunny, before spring break'], ['March', 'Around 27 °C; spring break crowds'],
         ['April', 'Semana Santa busy and expensive; calmer by month-end'], ['May', 'Warm, quieter, surf season begins'], ['June', 'Hot and dry, good deals'],
         ['July', 'Peak heat; turtle nesting starts; summer holidays'], ['August', 'Hot, humid, storms late in the month; good fishing'], ['September', 'Wettest month, highest storm risk, lowest prices'],
         ['October', 'Storms easing; fishing tournaments'], ['November', 'Dry, warm, good value until Thanksgiving'], ['December', 'Peak season starts; whale season from 15 December']]) +
     h2('Whale watching season') + p('Humpback and gray whales spend the winter off Los Cabos. Licensed boats may only run whale tours from 15 December 2026 to 15 April 2027, and the best sightings are usually from late January through February. Boats must stay at least 60 metres from whales (80 metres from a mother and calf) and stay no more than 30 minutes with one whale; licensed operators fly an official Semarnat flag with a permit number. Gray whales are also seen from shore and on fishing trips from January to March.') +
     h2('Other seasons that matter') + ul(['<strong>Sport fishing</strong>: striped marlin from about November to March; blue and black marlin peak from July to October.', '<strong>Surf</strong>: the Pacific side and spots like Zippers work best on summer south swells, roughly May to October; Cerritos near Todos Santos suits beginners year-round.', '<strong>Turtles</strong>: nesting from about July, with hatchling releases later in the year and into spring around Todos Santos.', '<strong>Snorkeling and diving</strong>: the water is warmest from about June to October; Cabo Pulmo is good most of the year.']) +
     h2('Booking tips for busy weeks') + ul(['Book hotels and the airport ride early for Christmas, New Year, spring break and Easter.', 'Leave more time to reach the airport on Saturdays and holiday weekends.', 'In hurricane season, choose flexible rates and check the forecast a few days before flying.', 'Bars stay open over Easter in Baja California Sur (no dry law), so Semana Santa is busy. See ' + C['night'] + '.']),
     [('What is the best month to visit Los Cabos?', 'February is hard to beat: dry, mild and the peak of whale season; for value, try May or November.'), ('When is hurricane season in Los Cabos?', 'The Pacific season runs from mid-May to November; the risk is highest in September.'), ('When can I see whales in Los Cabos?', 'From 15 December 2026 to 15 April 2027, best from late January through February.'), ('Is Los Cabos too hot in summer?', 'July to September is very hot and humid, with highs around 34 °C; mornings and evenings are best for outdoor plans.'), ('When is Los Cabos cheapest?', 'Late summer and early autumn, especially September and October.'), ('How much is a private transfer from SJD to San José del Cabo?', 'From USD 72 per vehicle, one way, with Airport Transportation (December 2026).')],
     [S_LP_TIME, S_WHALE, S_LP_CSL],
     img('best-time-to-visit-los-cabos', 'Humpback whale tail near Cabo San Lucas', 'Photorealistic photo of a humpback whale tail rising out of deep blue water off the coast of Baja California, desert mountains on the horizon, soft winter light, no boats close, no text, no logos.'),
     img('los-cabos-best-season', 'Best season to visit Los Cabos'))

# ------------------------------------------------------------------ 1574 Day trips
post(1574, 6230, 'Day Trips From Los Cabos: Todos Santos, Cabo Pulmo, La Paz',
     'The best day trips from Los Cabos: Todos Santos, Cerritos surf, Cabo Pulmo reef, Santiago hot springs, the East Cape and La Paz, with drive times and costs.',
     'The easiest day trips from Los Cabos are Todos Santos (about 1 hour from Cabo San Lucas), Cerritos beach for surf lessons, and San José del Cabo\'s art walk. With a full day, snorkel the reef at Cabo Pulmo (1½–2 hours, last stretch on dirt road) or go to La Paz (2–2½ hours) for whale sharks, sea lions and Balandra beach. A private driver costs from USD 192 one way to Todos Santos and USD 308 to La Paz; ask us for a day hire.',
     [('Closest', 'San José del Cabo, Corridor beaches (20–40 min)'), ('Most popular', 'Todos Santos (about 1 h)'), ('Best snorkeling', 'Cabo Pulmo (1½–2 h)'), ('Whale sharks', 'La Paz, about Oct–May'), ('Hot springs', 'Santiago (about 1½ h)'), ('Private ride', 'Todos Santos from USD 192 one way')],
     h2('1. Todos Santos and El Pescadero') + p('A Pueblo Mágico about an hour north of Cabo San Lucas on Highway 19, with galleries and craft shops around the plaza, an 18th-century mission, the Hotel California and good restaurants. Walk to the Punta Lobos cliffs to watch fishermen launch their boats and hear sea lions. Turtle hatchlings are released on nearby beaches from about December to mid-April. On the way, El Pescadero and Playa Los Cerritos have surf schools (lessons roughly MXN 300–500 an hour) and a calm corner for beginners.') +
     h2('2. Cabo Pulmo National Park') + p('A protected reef on the East Cape and a UNESCO World Heritage site, about 1½ to 2 hours from San José del Cabo, with the last 15 km on a dirt road. It has some of the best snorkeling and diving in Mexico: schools of jacks, rays, turtles and, in season, bull sharks. Snorkel trips with local operators cost roughly MXN 600–900 and dives MXN 1,200–1,800. Fill up with fuel in San José; stations are scarce beyond it.') +
     h2('3. La Paz and Espíritu Santo') + p('The state capital, about 2 to 2½ hours from Cabo San Lucas via Todos Santos. Snorkel with whale sharks (season about October to May, peaking January to April; tours MXN 2,000–3,500), swim with sea lions at Los Islotes, or take a boat to Espíritu Santo island for kayaking and beach lunches. Balandra beach is free, but a digital pass may be needed for afternoon slots. Walk the malecón at sunset. Leave by 7 am for a day trip, or stay a night.') +
     h2('4. Santiago, hot springs and waterfalls') + p('Inland from the East Cape, about 55 km from San José del Cabo. The Cañón de la Zorra has a waterfall pool about 12 metres high, and Santa Rita and El Chorro have natural hot springs (Santa Rita is closed on Wednesdays). For a longer hike, the Sierra de la Laguna rises behind it.') +
     h2('5. Los Barriles and the East Cape') + p('About 1½ hours from Cabo San Lucas. Kitesurfing and windsurfing from about November to March, mobula rays leaping and whales from January to March, and quiet beaches for paddleboarding on calm days. Half-day kite lessons cost roughly MXN 1,500–2,500.') +
     h2('6. Closer to home') + ul(['<strong>San José del Cabo</strong>: the estuary (good for birds), the 1730 mission and the Thursday Art Walk, 5–9 pm, roughly November to June.', '<strong>Chileno and Santa María bays</strong>: the easiest snorkeling, free entry; Chileno has rentals and showers.', '<strong>Whale shark snorkeling from Cabo</strong>: some marinas run trips to juvenile whale sharks closer by, November to May (MXN 900–1,800), saving the drive to La Paz.']) +
     h2('Getting there') + p('Roads are good but distances are long, and there is little fuel or phone signal between towns. Buses run to Todos Santos and La Paz; Uber is limited outside town and drivers may refuse long trips. A private driver lets you stop where you like; we can quote a full day, and one-way rides from the airport start at USD 192 to Todos Santos, USD 178 to Los Barriles and USD 308 to La Paz.') + C_SEASON,
     [('What is the best day trip from Cabo?', 'Todos Santos for an easy day; Cabo Pulmo for snorkeling; La Paz for whale sharks.'), ('How far is Todos Santos from Cabo San Lucas?', 'About an hour by road on Highway 19.'), ('Can you do La Paz as a day trip?', 'Yes, but it is a long day (2–2½ hours each way); leave early or stay a night.'), ('When can you swim with whale sharks in La Paz?', 'About October to May, best from January to April.'), ('Is Cabo Pulmo worth it?', 'Yes for snorkelers and divers: it is one of Mexico\'s healthiest reefs.'), ('How much is a private transfer from SJD to Todos Santos?', 'From USD 192 per minivan, one way, with Airport Transportation (December 2026).')],
     [S_MTL_TRIPS, S_LP_TRIPS, S_LP_CSL],
     img('day-trips-from-los-cabos', 'Colorful street in Todos Santos, Baja California Sur', 'Photorealistic photo of a quiet colorful street in Todos Santos, Baja California Sur, with low colonial buildings, bougainvillea and palm trees, desert mountains behind, afternoon light, no readable signs, no text, no logos.'),
     img('los-cabos-day-trips', 'Day trips from Los Cabos'))

# ------------------------------------------------------------------ 1614 Nightlife
post(1614, 6694, 'Los Cabos Nightlife: The Best Bars and Clubs',
     'Los Cabos nightlife guide: Cabo Wabo, El Squid Roe and Marina Boulevard, Médano Beach bars, San José del Cabo\'s art walk and rooftops, prices and safety tips.',
     'Cabo San Lucas is the party town: Marina Boulevard has Cabo Wabo Cantina, El Squid Roe and Pink Kitty, open from about 9 pm to 3 am, and Médano Beach has day-to-night bars like Mango Deck and Mandala. San José del Cabo has no club scene but has rooftop bars and the Thursday Art Walk. Most clubs are free or MXN 200–400 at the door. Bars stay open over Easter, as Baja California Sur has no dry law.',
     [('Party hub', 'Marina Boulevard, Cabo San Lucas'), ('Beach bars', 'Médano Beach'), ('Quieter evenings', 'San José del Cabo'), ('Club hours', 'About 9 pm – 3 am'), ('Door charge', 'Often free; MXN 200–400 at events'), ('Getting back', 'Authorised taxis; agree the price first')],
     h2('Cabo San Lucas: Marina Boulevard') + ul([
         '<strong>Cabo Wabo Cantina</strong>: the rock bar, with live music on many high-season nights and its own tequila; usually free entry.',
         '<strong>El Squid Roe</strong>: three floors, around 1,500 people, waiters dancing on the bar; free most nights.',
         '<strong>Pink Kitty</strong>: neon, DJs and a young crowd; cover around MXN 200–400 in high season.',
         '<strong>Guerrero Street</strong>: cheaper cantinas, Hard Rock Cafe with live music and Baja Brewing Company for craft beer.']) +
     h2('Médano Beach: from afternoon to night') + ul([
         '<strong>Mango Deck</strong>: loud and fun, with games and buckets of beer; all-day happy hour.',
         '<strong>Mandala Beach Club</strong>: a beach club by day (day passes roughly MXN 500–1,200) and a club at night, with table minimums; book ahead in peak season.',
         '<strong>The Office on the Beach</strong> and <strong>Billygan\'s Island</strong>: calmer, with better food and feet-in-the-sand tables.']) +
     h2('San José del Cabo: slower evenings') + p('San José has no big clubs. On Thursdays, roughly from November to June, the Art Walk opens the galleries around Calle Obregón and the plaza from about 5 to 9 pm, with live music and wine. Rooftops and courtyard bars around the center serve mezcal cocktails, and many restaurants turn into bars after dinner. See ' + C['food'] + '.') +
     h2('Sunset and boat parties') + p('Sunset cruises leave the Cabo San Lucas marina most evenings, passing the Arch with drinks and music; booze cruises run in the afternoon. Book with licensed operators and check what\'s included.') +
     h2('Costs') + ul(['Beer in a bar: roughly MXN 60–120; cocktails MXN 150–300 in clubs.', 'Covers: often free; MXN 200–400 for events and high season.', 'Table service at beach clubs: minimums vary, ask before you sit.']) +
     h2('Staying safe at night') + ul(['Use white authorised taxis from official stands and confirm the price first; avoid "cheap taxi" offers outside clubs.', 'Uber works in town but is not always available late.', 'Buy drinks from the bar, keep them in sight, and stay with your group after midnight.', 'Watch pockets in crowded clubs like El Squid Roe.', 'For a group of friends, a pre-booked private ride back to a Corridor or Pacific-side hotel avoids late-night haggling.']) +
     h2('Easter and holidays') + p('Unlike Jalisco (Puerto Vallarta), Baja California Sur has no dry law over Holy Week, so bars and clubs stay open and Semana Santa is one of the busiest party weeks. Spring break in March is the loudest time on Médano Beach. See ' + C['season'] + '.') + C_SEASON,
     [('Where is the nightlife in Cabo?', 'On Marina Boulevard in Cabo San Lucas and at Médano Beach.'), ('What time do clubs close in Cabo?', 'Usually around 3 am, some later.'), ('Is there nightlife in San José del Cabo?', 'Quieter: rooftop bars, restaurants and the Thursday Art Walk, no big clubs.'), ('Is there a cover charge in Cabo clubs?', 'Often free; around MXN 200–400 for events and in high season.'), ('Is Cabo safe at night?', 'The nightlife areas are busy and generally safe; use authorised taxis and watch your drinks.'), ('How much is a private transfer from SJD to Cabo San Lucas?', 'From USD 83 per minivan, one way, with Airport Transportation (December 2026).')],
     [S_MTL_NIGHT, S_LP_CSL],
     img('los-cabos-nightlife', 'Cabo San Lucas marina at night', 'Photorealistic photo of the Cabo San Lucas marina at night, yachts with lights reflected in the water, waterfront restaurants and bars glowing, rocky hills behind, no faces, no readable signs, no text, no logos.'),
     img('cabo-nightlife', 'Nightlife in Los Cabos'))

# ------------------------------------------------------------------ 1615 Restaurants + local food (1616 merged in)
post(1615, 6701, 'Where to Eat in Los Cabos: Best Restaurants and Local Food',
     'Where to eat in Los Cabos: MICHELIN-listed Cocina de Autor, Acre, Flora Farms and Metate, Todos Santos picks, fish tacos, chocolate clams and Baja dishes.',
     'Los Cabos has a MICHELIN Guide: Cocina de Autor at Grand Velas has one star, Acre and Flora Farms (both in the San José del Cabo foothills) hold Green Stars, and Metate (Cabo San Lucas) and Cocina de Campo (El Pescadero) are Bib Gourmands. For local food, try fish and shrimp tacos, chocolate clams, aguachile, smoked marlin and Baja wines. San José del Cabo\'s center is the best area for an evening of eating.',
     [('One MICHELIN star', 'Cocina de Autor (Corridor)'), ('Green Stars', 'Acre, Flora Farms'), ('Bib Gourmand', 'Metate, Flora Farms, Cocina de Campo'), ('Best food town', 'San José del Cabo'), ('Must-try', 'Fish tacos, chocolate clams, smoked marlin'), ('From SJD', 'San José USD 72, Cabo San Lucas USD 83')],
     h2('The MICHELIN Guide in Los Cabos (2026)') + ul([
         '<strong>Cocina de Autor</strong> at Grand Velas, Tourist Corridor: one MICHELIN star, an eight-course tasting menu.',
         '<strong>Acre</strong>, San José del Cabo foothills: Green Star, farm-to-table cooking from its own farm.',
         '<strong>Flora Farms Kitchen</strong> (Flora\'s Field Kitchen): Green Star and Bib Gourmand; farm dining, garden tours and cooking classes; book well ahead.',
         '<strong>Metate</strong>, Cabo San Lucas: Bib Gourmand, tacos and grilled meats at fair prices.',
         '<strong>Cocina de Campo</strong>, El Pescadero: Bib Gourmand, on the way to Todos Santos.',
         '<strong>Recommended</strong>: Manta, Comal (Chileno Bay) and Los Tres Gallos in Cabo San Lucas; Lumbre (live-fire grill, zarandeado-style fish), Árbol, Carbón Cabrón, Nao, Omakai and Mezcal (Montage) around San José; Benno, Dūm, Oystera and Tenoch in Todos Santos.']) +
     h2('Where to eat by area') + ul([
         '<strong>San José del Cabo</strong>: the historic center and the Art District are full of restaurants, from taquerías to chef-led places; pair dinner with the Thursday Art Walk.',
         '<strong>Cabo San Lucas</strong>: the marina for seafood and views, Médano Beach for feet-in-the-sand lunches, and side streets for cheaper taquerías.',
         '<strong>Tourist Corridor</strong>: resort restaurants with sea views, often the most expensive.',
         '<strong>Todos Santos and El Pescadero</strong>: a growing food scene with farm restaurants; worth a lunch on a day trip. See ' + C['trips'] + '.']) +
     h2('Traditional food of Baja California Sur') + ul([
         '<strong>Fish and shrimp tacos</strong>: battered and fried, Baja-style, with cabbage, salsa and cream.',
         '<strong>Almejas chocolatas</strong> (chocolate clams): named for their brown shell, often grilled or baked with butter and cheese.',
         '<strong>Machaca</strong>: dried shredded beef or fish, a northern Mexican staple, often with eggs at breakfast.',
         '<strong>Smoked marlin</strong>: in tacos, tostadas or empanadas.',
         '<strong>Aguachile and ceviche</strong>: raw shrimp or fish cured in lime with chiles.',
         '<strong>Pescado zarandeado</strong>: whole butterflied fish grilled over coals.',
         '<strong>Damiana</strong>: a local herbal liqueur, and wines from the Valle de Guadalupe further north in Baja.']) +
     h2('Eating well for less') + ul(['Taquerías and fish-taco stands are the best value; busy stands are the safest.', 'Lunch menus are cheaper than dinner in sit-down places.', 'Carry pesos for small places; many don\'t take cards.', 'Tip 10–15% in restaurants.']) +
     h2('Booking tips') + p('Reserve MICHELIN-listed and farm restaurants days or weeks ahead in high season (December to April). Flora Farms and Acre are in the foothills above San José: a pre-booked driver saves you finding the dirt roads at night, and lets everyone enjoy a drink. See ' + C['night'] + ' for after dinner.') + C_SEASON,
     [('What is the best restaurant in Los Cabos?', 'Cocina de Autor holds a MICHELIN star; Acre and Flora Farms have Green Stars.'), ('What food is Los Cabos known for?', 'Fish tacos, chocolate clams, smoked marlin, aguachile and machaca.'), ('Where should I eat in San José del Cabo?', 'Around the historic center and Art District; try Lumbre, Nao or Carbón Cabrón.'), ('Do I need to book Flora Farms?', 'Yes, well ahead, especially in high season.'), ('What are chocolate clams?', 'Large local clams with a brown shell, usually grilled or baked.'), ('How much is a private transfer from SJD to San José del Cabo?', 'From USD 72 per vehicle, one way, with Airport Transportation (December 2026).')],
     [S_MICH, S_MICH_ART, S_LP_CSL],
     img('where-to-eat-los-cabos', 'Fish tacos with lime and salsa in Los Cabos', 'Photorealistic close photo of Baja-style fish tacos on a plate with cabbage, lime wedges and salsa, on a rustic wooden table outdoors with the sea blurred in the background, no faces, no text, no logos.'),
     img('los-cabos-restaurants', 'Restaurants in Los Cabos'))

# ------------------------------------------------------------------ 1617 Things to do
post(1617, 6712, 'Things to Do in Los Cabos: The Arch, Snorkeling and More',
     'Top things to do in Los Cabos: boat to the Arch and Lovers Beach, snorkel Chileno and Santa María, whales, fishing, Flora Farms, the Art Walk and Todos Santos.',
     'Start with a boat or kayak to El Arco and Lovers Beach from Médano Beach, then snorkel at Chileno or Santa María Bay, walk San José del Cabo\'s Thursday Art Walk, and take a day trip to Todos Santos. In season, add whale watching (15 December to 15 April) and sport fishing. Most of these take half a day, and the two towns are 30 to 45 minutes apart.',
     [('Must-see', 'El Arco and Lovers Beach (by boat)'), ('Snorkeling', 'Chileno and Santa María bays'), ('Whales', '15 Dec – 15 Apr'), ('Culture', 'San José Art Walk, Thursdays'), ('Day trip', 'Todos Santos, about 1 h'), ('From SJD', 'Cabo San Lucas USD 83')],
     h2('1. El Arco, Lovers Beach and Divorce Beach') + p('The granite arch at Land\'s End is the symbol of Cabo. Water taxis, glass-bottom boats and kayaks leave from Médano Beach and the marina; go early for calmer water. Boats drop you at Lovers Beach (Playa del Amor), where the Sea of Cortés side is calm and the Pacific side (Divorce Beach) is dangerous for swimming.') +
     h2('2. Snorkel Chileno or Santa María Bay') + p('Two sheltered bays on the Tourist Corridor with easy sandy entry, reef fish and puffer fish. Entry is free; Chileno has showers and rentals, Santa María has no facilities. Arrive early for shade.') +
     h2('3. Whale watching') + p('Humpback and gray whales winter off Los Cabos. Licensed tours run from 15 December 2026 to 15 April 2027, best from late January through February; look for the Semarnat flag on the boat. See ' + C['season'] + '.') +
     h2('4. Sport fishing') + p('Cabo calls itself the marlin capital: half- and full-day charters leave the marina for striped marlin (about November to March), blue and black marlin (July to October), tuna and dorado. Many boats release billfish.') +
     h2('5. San José del Cabo and the Art Walk') + p('The older town has a mission church, galleries and the estuary. On Thursdays, roughly November to June, galleries open late (about 5–9 pm) with music in the plaza. Stay for dinner; see ' + C['food'] + '.') +
     h2('6. Hike Mount Solmar or the Sierra de la Laguna') + p('A guided morning hike up Mount Solmar gives views over the Arch and both seas; bring plenty of water. Further away, the Sierra de la Laguna has pine forests and waterfalls.') +
     h2('7. Surf at Cerritos or watch Zippers') + p('Beginners learn at Playa Los Cerritos near Todos Santos; experienced surfers ride Zippers near San José on summer south swells (about May to October).') +
     h2('8. Farm dinner at Flora Farms or Acre') + p('Both hold MICHELIN Green Stars in the foothills above San José; book well ahead and take a driver.') +
     h2('9. Médano Beach') + p('The busy swimming beach of Cabo San Lucas, with beach bars, paddleboards and boats to the Arch. See ' + C['night'] + '.') +
     h2('10. A day trip') + p('Todos Santos (about 1 hour), Cabo Pulmo\'s reef (1½–2 hours) or La Paz for whale sharks and sea lions (2–2½ hours). See ' + C['trips'] + '.') +
     h2('Tips') + ul(['Book boat trips with licensed operators at the marina, not touts on the street.', 'Respect red flags; many beaches are not for swimming.', 'Reef-safe sunscreen and a hat: the sun is strong all year.', 'The two towns are 30–45 minutes apart by road; plan one area per day.']) + C_SEASON,
     [('What is the number one thing to do in Cabo?', 'A boat trip to El Arco and Lovers Beach.'), ('Can you walk to the Arch?', 'No; you reach it by boat, water taxi or kayak.'), ('Where is the best snorkeling in Los Cabos?', 'Chileno and Santa María bays nearby, or Cabo Pulmo on a day trip.'), ('When is the San José Art Walk?', 'Thursday evenings, about 5–9 pm, roughly November to June.'), ('Is Lovers Beach safe for swimming?', 'Only on the calm Sea of Cortés side, not the Pacific side.'), ('How much is a private transfer from SJD to the Tourist Corridor?', 'From USD 76 per minivan, one way, with Airport Transportation (December 2026).')],
     [S_LP_CSL, S_WHALE, S_MTL_TRIPS],
     img('things-to-do-los-cabos', 'Kayaks near Lovers Beach and the Arch in Cabo', 'Photorealistic wide photo of two kayaks on calm turquoise water near a white sand cove framed by granite rocks at Land\'s End, Cabo San Lucas, people small and far away, bright morning light, no text, no logos.'),
     img('los-cabos-things-to-do', 'Things to do in Los Cabos'))

# ================================================================== PUERTO VALLARTA
# ------------------------------------------------------------------ 1618 Beaches
post(1618, 6722, 'Best Beaches in Puerto Vallarta: Los Muertos to Yelapa',
     'The best beaches in Puerto Vallarta: Los Muertos and Conchas Chinas in town, Mismaloya and Los Arcos, Colomitos and Yelapa by boat, and family beaches up north.',
     'In town, Playa Los Muertos in the Zona Romántica is the lively beach with restaurants and the pier, and Conchas Chinas just south is quieter with rock pools. South along the coast, Mismaloya is the base for snorkeling at Los Arcos, and from Boca de Tomatlán you hike or take a water taxi to Colomitos cove and Yelapa village. For calm water for children, Playa de Oro in the Hotel Zone and the beaches of Nuevo Vallarta and Bucerías are good.',
     [('Lively', 'Playa Los Muertos (Zona Romántica)'), ('Quiet in town', 'Conchas Chinas'), ('Snorkeling', 'Los Arcos from Mismaloya'), ('Boat-only', 'Colomitos, Yelapa, Las Caletas'), ('Families', 'Playa de Oro, Nuevo Vallarta, Bucerías'), ('From PVR', 'Los Muertos USD 80, Mismaloya USD 140')],
     h2('Beaches in town') + ul([
         '<strong>Playa Los Muertos</strong>: the busiest beach, in the Zona Romántica, with beach restaurants, bars, vendors and the Los Muertos pier where water taxis leave for the south coast. Great for people-watching and sunsets.',
         '<strong>Playa Camarones</strong>: just off the northern end of the Malecón, with soft sand, seafood and water sports like paddleboarding and parasailing.',
         '<strong>Playa de Oro</strong>: in the Hotel Zone, Blue Flag certified, with kayaks and calmer water.',
         '<strong>Conchas Chinas</strong>: just south of Los Muertos, quieter, with tide pools among the rocks and good snorkeling on calm days.']) +
     h2('The south coast (Highway 200)') + ul([
         '<strong>Las Gemelas</strong> and <strong>Palmares</strong>: small, pretty coves below the road, with fewer crowds and shallow water.',
         '<strong>Mismaloya</strong>: about 30–50 minutes south, known from the film <em>The Night of the Iguana</em>; boats leave from here to snorkel and dive at the Los Arcos marine park.',
         '<strong>Boca de Tomatlán</strong>: where the road leaves the coast; water taxis go on to the beaches beyond.']) +
     h2('Boat-only beaches') + ul([
         '<strong>Playa Colomitos</strong>: a small turquoise cove backed by jungle, reached on foot from Boca de Tomatlán (a jungle trail) or by water taxi; no services, bring water.',
         '<strong>Yelapa</strong>: a fishing village with a calm bay, beach restaurants and a waterfall walk, reached only by boat from Los Muertos pier or Boca de Tomatlán.',
         '<strong>Las Caletas</strong>: a private beach visited on organised day tours, with snorkeling and activities.',
         '<strong>Las Ánimas and Quimixto</strong>: further down the same coast, with beach restaurants and trails.']) +
     h2('North of the airport: Riviera Nayarit') + ul(['<strong>Nuevo Vallarta</strong>: long flat beaches in front of the big resorts; gentle for children.', '<strong>Bucerías</strong>: a long, shallow beach with a relaxed small-town feel.', '<strong>Punta Mita</strong>: surf breaks and the boat base for the Marietas Islands (access to the Hidden Beach is limited and only with licensed tours).', '<strong>Sayulita and San Pancho</strong>: surf towns about an hour north.']) +
     h2('Beach tips') + ul(['All beaches in Mexico are public, even in front of hotels.', 'Watch for flags and currents, especially on open beaches north and on the Pacific swell days.', 'Water taxis from Los Muertos pier usually run from morning to late afternoon; check the last boat back.', 'Bring cash for water taxis and beach restaurants.']) + V_SEASON,
     [('What is the best beach in Puerto Vallarta?', 'Los Muertos for atmosphere, Conchas Chinas for quiet, Colomitos for scenery.'), ('Which Puerto Vallarta beaches are good for children?', 'Playa de Oro, Nuevo Vallarta and Bucerías, with gentle water.'), ('How do you get to Yelapa?', 'Only by boat, from Los Muertos pier or Boca de Tomatlán.'), ('Where can I snorkel near Puerto Vallarta?', 'Los Arcos marine park from Mismaloya, Conchas Chinas on calm days, and the Marietas Islands on a tour.'), ('Are beaches public in Puerto Vallarta?', 'Yes, all beaches in Mexico are public.'), ('How much is a private transfer from PVR to Playa Los Muertos?', 'From USD 80 per sedan, one way, with Airport Transportation (December 2026).')],
     [S_HC_PV, S_LP_PV],
     img('best-beaches-puerto-vallarta', 'Cove with turquoise water near Puerto Vallarta', 'Photorealistic wide photo of a small turquoise cove backed by green jungle hills on the coast south of Puerto Vallarta, Mexico, a few small boats, people tiny in the distance, bright light, no text, no logos.'),
     img('puerto-vallarta-beaches', 'Beaches in Puerto Vallarta'), place='V')

# ------------------------------------------------------------------ 1619 Restaurants + traditional dishes (1620 merged in)
post(1619, 6735, 'Where to Eat in Puerto Vallarta: Restaurants and Dishes',
     'Where to eat in Puerto Vallarta: La Palapa, El Arrayán, Tintoque, Café des Artistes, the Monday taco market, and dishes like pescado zarandeado and birria.',
     'For a beach sunset dinner, La Palapa on Los Muertos beach; for regional Mexican food, El Arrayán; for modern Mexican, Tintoque or Café des Artistes. Locals eat at the Mercado Municipal, at taco stands in the Zona Romántica and at El Mesón de la Viuda for birria. Try pescado zarandeado, aguachile, birria with consommé and tortas ahogadas, and a raicilla, the local agave spirit.',
     [('Sunset on the sand', 'La Palapa (Los Muertos)'), ('Regional Mexican', 'El Arrayán'), ('Fine dining', 'Tintoque, Café des Artistes'), ('Cheap and local', 'Mercado Municipal, taco stands'), ('Must-try', 'Pescado zarandeado, birria, aguachile'), ('From PVR', 'Zona Romántica USD 80')],
     h2('Restaurants worth booking') + ul([
         '<strong>La Palapa</strong> (Zona Romántica): grilled seafood, ceviche and tostadas on Los Muertos beach, with sunset over the pier; roughly MXN 400–700 a person.',
         '<strong>El Arrayán</strong> (Zona Romántica): regional Mexican cooking, pescado zarandeado, black aguachile and mezcal; MXN 400–700.',
         '<strong>Tintoque</strong> (Zona Romántica): contemporary Mexican with wood fire and Pacific seafood; MXN 800–1,500.',
         '<strong>Café des Artistes</strong> (Centro): long-running fine dining mixing French and Mexican; MXN 600–1,000.',
         '<strong>La Red de Don Toño</strong>: smoked marlin tostadas and whole grilled fish; MXN 250–400.']) +
     h2('Where locals eat') + ul([
         '<strong>Mercado Municipal (Río Cuale)</strong>: comida corrida set lunches and seafood stalls upstairs, about MXN 80–130.',
         '<strong>El Mesón de la Viuda</strong> (Centro): Jalisco-style beef birria with consommé, MXN 150–280.',
         '<strong>Mariscos Guicho</strong>: green ceviche and crab tostadas, MXN 150–300.',
         '<strong>Taco stands</strong> behind the Zona Romántica: al pastor, bistec and suadero at about MXN 28–40 a taco; El Barracuda for fish tacos.',
         '<strong>Tortas y Hamburguesas Karina</strong>: tortas ahogadas late into the night, cash only.',
         '<strong>Monday night taco market</strong> in the Zona Romántica: several blocks of stalls, tacos about MXN 30–50.']) +
     h2('Traditional dishes of Puerto Vallarta and the coast') + ul([
         '<strong>Pescado zarandeado</strong>: a whole fish butterflied, marinated in chile and grilled over mesquite in a wire basket; a Nayarit speciality.',
         '<strong>Birria de res</strong>: beef braised in dried-chile broth, eaten with the consommé.',
         '<strong>Aguachile</strong>: raw shrimp cured in lime with green or black chile.',
         '<strong>Tortas ahogadas</strong>: Guadalajara rolls filled with carnitas and "drowned" in spicy tomato sauce.',
         '<strong>Ceviche, smoked marlin and crab tostadas</strong> at every beach restaurant.',
         '<strong>Raicilla</strong>: a local agave spirit from the mountains of Jalisco, related to mezcal; <strong>tuba</strong>, a coconut-palm drink sold on the Malecón.',
         '<strong>Mango with chile</strong> and fresh juices from market stands.']) +
     h2('Beyond town') + p('Take the boat to Yelapa for grilled fish on the beach, or head north to Bucerías and La Cruz de Huanacaxtle (with its Sunday market) for seafood by the bay. Sayulita has casual surf-town taquerías. See ' + V['beaches'] + '.') +
     h2('Tips') + ul(['Reserve the popular restaurants in high season (December to April).', 'Busy stands are the safest; drink bottled or purified water.', 'Carry pesos for markets and taco stands.', 'Tip 10–15% in restaurants.']) + V_SEASON,
     [('What food is Puerto Vallarta known for?', 'Pescado zarandeado, aguachile, birria and fresh ceviche.'), ('Where is the best sunset dinner in Puerto Vallarta?', 'La Palapa on Los Muertos beach is a classic.'), ('Where do locals eat in Puerto Vallarta?', 'The Mercado Municipal, taco stands in the Zona Romántica and birria spots in Centro.'), ('What is raicilla?', 'A local agave spirit from the Jalisco mountains, related to mezcal.'), ('Is street food safe in Puerto Vallarta?', 'Generally yes at busy stands with many local customers.'), ('How much is a private transfer from PVR to the Zona Romántica?', 'From USD 80 per sedan, one way, with Airport Transportation (December 2026).')],
     [S_MTL_PV, S_LP_PV],
     img('where-to-eat-puerto-vallarta', 'Grilled pescado zarandeado on a beach table in Puerto Vallarta', 'Photorealistic close photo of a whole grilled butterflied fish with chile marinade on a plate with tortillas, lime and salsa, on a beach restaurant table with the sea blurred behind, no faces, no text, no logos.'),
     img('puerto-vallarta-restaurants', 'Restaurants in Puerto Vallarta'), place='V')

# ------------------------------------------------------------------ 1621 By season
post(1621, 6759, 'Puerto Vallarta by Season: What to Do Each Month',
     'Puerto Vallarta by season: whales from December to March, spring break, Pride in May, summer turtle releases, Day of the Dead and the Guadalupe festival.',
     'Winter (December to April) is dry and warm, with humpback whales in Banderas Bay peaking in February and the highest prices. Spring brings Carnaval, the Banderas Bay Regatta and Semana Santa; late May is Vallarta Pride. Summer (July to October) is hot and rainy, with turtle releases from July and the lowest prices in September and October. Autumn has Independence Day, Día de Muertos and the Festival Gourmet in November, and December ends with the Guadalupe processions and Christmas.',
     [('Whales', 'December to March, peak February'), ('Driest', 'December to April'), ('Rainy', 'July to October'), ('Cheapest', 'September and October'), ('Pride', 'Last week of May'), ('From PVR', 'Hotel Zone USD 67')],
     h2('Winter: December to February') + ul([
         '<strong>Whale watching</strong>: humpbacks arrive in Banderas Bay to breed and calve, peaking in February; gray whales are seen occasionally.',
         '<strong>Fiestas de Guadalupe</strong>: daily processions to the cathedral with music and food in early December, ending on the 12th.',
         '<strong>Christmas and New Year</strong>: fireworks on the Malecón; the busiest and priciest weeks.',
         '<strong>January</strong>: Three Kings Day (6 January) and the patron saint festival in the mountain town of San Sebastián del Oeste.',
         '<strong>February</strong>: Carnaval, and the best whale month.']) +
     h2('Spring: March to May') + ul([
         '<strong>March</strong>: spring break (the loudest stretch) and the Banderas Bay Regatta.',
         '<strong>Semana Santa</strong> (March or April): Mexican families fill the beaches. Jalisco closes bars on Holy Thursday and Good Friday.',
         '<strong>May</strong>: the Festival Cultural de Mayo, then Vallarta Pride in the last week of May, when hotels fill quickly; otherwise good deals.']) +
     h2('Summer: June to August') + ul([
         '<strong>1 June</strong>: Navy Day in the port.',
         '<strong>Turtle releases</strong>: supervised sea turtle hatchling releases begin in July at hotels and conservation camps.',
         '<strong>Diving and snorkeling</strong>: the warmest, clearest water of the year at Los Arcos and the Marietas Islands.',
         'Hot (up to about 32 °C / 90 °F) and humid, with rain mostly in the afternoon or at night from July; waterfalls and jungle are green.']) +
     h2('Autumn: September to November') + ul([
         '<strong>15–16 September</strong>: Independence Day, with the Grito and fireworks.',
         '<strong>September and October</strong>: the quietest and cheapest months, with the most rain and the highest storm risk.',
         '<strong>31 October – 2 November</strong>: Halloween parties and Día de Muertos altars along the Malecón.',
         '<strong>November</strong>: drier and sunny again; the Festival Gourmet Internacional brings guest chefs to local restaurants. See ' + V['food'] + '.']) +
     h2('What to do in any season') + ul(['Walk the Malecón and its sculptures at sunset.', 'Take a water taxi to Yelapa or Colomitos; see ' + V['beaches'] + '.', 'Snorkel Los Arcos from Mismaloya.', 'Visit the Botanical Garden south of town.', 'Day trip to San Sebastián del Oeste, a mountain town about 2 hours inland.']) +
     h2('Planning tips') + ul(['Book hotels and the airport ride early for Christmas, New Year, spring break, Easter and Pride.', 'In the rainy season, plan outdoor trips for the morning.', 'Whale tours: choose licensed operators and expect boats to keep their distance.', 'See ' + V['guide'] + ' for areas and what to know before you go.']),
     [('When is whale season in Puerto Vallarta?', 'December to March, peaking in February.'), ('When is the rainy season in Puerto Vallarta?', 'Roughly July to October, with most rain in the afternoon or at night.'), ('When is Vallarta Pride?', 'In the last week of May.'), ('What is the cheapest time to visit Puerto Vallarta?', 'September and October.'), ('When are turtle releases in Puerto Vallarta?', 'From about July into the autumn.'), ('How much is a private transfer from PVR to the Hotel Zone?', 'From USD 67 per sedan, one way, with Airport Transportation (December 2026).')],
     [S_LP_PV],
     img('puerto-vallarta-by-season', 'Humpback whale breaching in Banderas Bay', 'Photorealistic photo of a humpback whale breaching in Banderas Bay off Puerto Vallarta, green mountains along the coast in the background, a small tour boat far away, soft morning light, no text, no logos.'),
     img('puerto-vallarta-seasons', 'Puerto Vallarta by season'), place='V')

# ------------------------------------------------------------------ 1622 Reasons / travel guide
post(1622, 6780, 'Why Visit Puerto Vallarta: 8 Reasons and What to Know',
     'Eight reasons to visit Puerto Vallarta, from the Malecón and Zona Romántica to whales, Yelapa and Sayulita, plus where to stay, money and the airport ride.',
     'Puerto Vallarta mixes a real Mexican town with a long bay of beaches backed by jungle mountains: walk the Malecón, eat in the Zona Romántica, take a boat to Yelapa, watch whales in winter and surf in Sayulita. It is easy to reach, with the airport only about 10 minutes from the Hotel Zone, and private transfers start at USD 67.',
     [('Old town', 'Centro and the Malecón'), ('Food and nightlife', 'Zona Romántica'), ('Resorts', 'Marina Vallarta, Hotel Zone, Nuevo Vallarta'), ('Whales', 'December to March'), ('Day trips', 'Yelapa, Sayulita, San Sebastián'), ('From PVR', 'Old Town USD 67, Sayulita USD 194')],
     h2('8 reasons to visit') + ol([
         '<strong>The Malecón</strong>: a seafront promenade with bronze sculptures, street performers and sunsets over the bay, ending near the Our Lady of Guadalupe church with its crown-topped tower.',
         '<strong>A real Mexican town</strong>: cobbled streets, white houses with red-tile roofs and the Río Cuale island market in Centro.',
         '<strong>The food</strong>: from pescado zarandeado on the beach to fine dining and the Monday night taco market. See ' + V['food'] + '.',
         '<strong>Beaches for every taste</strong>: lively Los Muertos, quiet Conchas Chinas, and boat-only coves like Colomitos and Yelapa. See ' + V['beaches'] + '.',
         '<strong>Whales</strong>: humpbacks in Banderas Bay from December to March.',
         '<strong>Jungle and mountains</strong>: the Sierra Madre comes down to the sea, with waterfalls, the Botanical Garden and zip lines.',
         '<strong>The Zona Romántica</strong>: Mexico\'s best-known LGBTQ+-friendly beach neighborhood, with bars, restaurants and Pride in late May.',
         '<strong>Easy side trips</strong>: Sayulita and San Pancho surf towns, Punta Mita and the Marietas Islands, and the mountain town of San Sebastián del Oeste.']) +
     h2('Where to stay') + ul([
         '<strong>Zona Romántica</strong> (Old Town south of the river): walkable, restaurants and nightlife; USD 80 from the airport.',
         '<strong>Centro</strong>: the Malecón and cathedral; USD 67.',
         '<strong>Hotel Zone</strong>: beach hotels between Centro and the marina; USD 67.',
         '<strong>Marina Vallarta</strong>: closest to the airport, yachts and golf; USD 67.',
         '<strong>Nuevo Vallarta and Riviera Nayarit</strong>: large all-inclusives on long beaches north of the airport; USD 80 (Nuevo Vallarta) to USD 194 (Sayulita).',
         '<strong>Conchas Chinas and the south coast</strong>: hillside villas and quiet resorts; USD 87 and up.']) +
     h2('What to know before you go') + ul(['<strong>Money</strong>: the peso; US dollars are accepted in tourist areas but pesos get better prices. Cards work widely; carry cash for taxis and stands.', '<strong>Safety</strong>: the tourist areas are generally calm; use normal city sense at night and authorised taxis.', '<strong>Water</strong>: drink bottled or purified water.', '<strong>Getting around</strong>: city buses and taxis are cheap; Uber works in town but can\'t pick up at the airport terminal curb.', '<strong>Time zone</strong>: Puerto Vallarta and Nuevo Vallarta use central Mexico time.', '<strong>Sun and heat</strong>: strong all year; hat, water and reef-safe sunscreen.']) +
     h2('How many days?') + p('Four days covers the Malecón, the Zona Romántica, a beach day and a boat to Yelapa or Los Arcos. A week adds Sayulita, the Marietas Islands and, in winter, a whale trip.') + V_SEASON,
     [('Is Puerto Vallarta worth visiting?', 'Yes: it combines a real Mexican town, good food and varied beaches with jungle mountains.'), ('Which area is best to stay in Puerto Vallarta?', 'The Zona Romántica for walking and food; Marina Vallarta or the Hotel Zone for resorts; Nuevo Vallarta for all-inclusives.'), ('How far is the airport from Puerto Vallarta?', 'About 10 minutes to the Hotel Zone and 25–30 minutes to the Zona Romántica.'), ('Is Puerto Vallarta safe?', 'The tourist areas are generally calm; use normal precautions.'), ('Do I need pesos in Puerto Vallarta?', 'Dollars are accepted in tourist areas, but pesos get better prices.'), ('How much is a private transfer from PVR to Sayulita?', 'From USD 194 per sedan, one way, with Airport Transportation (December 2026).')],
     [S_LP_PV, S_HC_PV, S_MTL_PV],
     img('why-visit-puerto-vallarta', 'Malecón and bay at sunset in Puerto Vallarta', 'Photorealistic wide photo of the seafront promenade in Puerto Vallarta at sunset, palm trees, white houses with red tile roofs and green mountains behind, the bay glowing orange, people small and far away, no readable signs, no text, no logos.'),
     img('puerto-vallarta-travel-guide', 'Puerto Vallarta travel guide'), place='V')

MERGES = {1573: 1570, 1616: 1615, 1620: 1619}

if __name__ == '__main__':
    for x in P:
        json.dump(x, open(os.path.join(H, '%d.json' % x['id']), 'w'), ensure_ascii=False, indent=1)
        print(x['id'], len(x['title']), len(x['excerpt']), len(re.sub('<[^>]+>', ' ', x['content']).split()), x['title'])
    json.dump(dict(posts=P, merges={str(k): v for k, v in MERGES.items()}), open(os.path.join(H, 'batch.json'), 'w'), ensure_ascii=False)
    json.dump([x['id'] for x in P], open(os.path.join(H, 'index.json'), 'w'))
