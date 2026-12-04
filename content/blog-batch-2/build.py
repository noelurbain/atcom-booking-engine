"""Batch 2 of the blog clean-up (3 Dec 2026). Same rules as batch 1, written to the deeper standard from the start."""
import json, os
D = os.path.dirname(__file__) or '.'

def faq(title, items):
    return '<h2>FAQ: ' + title + '</h2>' + ''.join('<h3>' + q + '</h3><p>' + a + '</p>' for q, a in items)
def src(items):
    return '<h2>Sources</h2><ul>' + ''.join("<li><a href='%s' rel='noopener'>%s</a></li>" % (u, t) for t, u in items) + '</ul>'
def tbl(head, rows):
    return '<table><thead><tr>' + ''.join('<th>' + h + '</th>' for h in head) + '</tr></thead><tbody>' + ''.join('<tr>' + ''.join('<td>' + c + '</td>' for c in r) + '</tr>' for r in rows) + '</tbody></table>'
def steps(items):
    return '<ol>' + ''.join('<li>' + i + '</li>' for i in items) + '</ol>'
def upd(prices=''):
    return '<p><em>Updated December 2026. Facts were checked on the official or primary sources listed at the end' + (('; our prices are the live prices on our ' + prices + ' booking page on 3 December 2026') if prices else '') + '. They can change, so check again close to your trip.</em></p>'
LATE = ("<h2>Late arrivals, accessibility and car seats</h2><ul>"
        "<li><strong>Late flights:</strong> a pre-booked driver tracks your flight and waits if you land late, so you are not left negotiating at the curb at night.</li>"
        "<li><strong>Wheelchairs:</strong> say so when you book so a suitable vehicle is sent.</li>"
        "<li><strong>Car seats:</strong> taxis rarely carry them. Add child or booster seats to a private transfer so they are fitted before you land.</li></ul>")
FIG = '{{INLINE}}'
P = []

# ---------- Cancún ----------
P.append(dict(id=1127, old_att=2366,
 title='Cancún Airport to Your Hotel: Every Option, With Prices',
 excerpt='How to get from Cancún Airport (CUN) to the Hotel Zone, Playa del Carmen and Tulum: ADO buses, airport taxis, the "shark tank" and private transfers from USD 44.',
 image=dict(filename='cancun-airport-cun-to-cancun-hotel-zone', alt='Cancún Hotel Zone beach and lagoon seen from the road',
  prompt='Photorealistic wide photo of the Cancún Hotel Zone, Mexico: the boulevard between the turquoise Caribbean and the Nichupté lagoon on a sunny day, a white private van on the road, no text, no logos, no visible faces.'),
 inline=dict(filename='cancun-airport-arrivals-private-transfer', alt='Arrivals at Cancún International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> from Cancún International Airport (CUN) you can take an ADO bus (cheapest, to downtown Cancún and Playa del Carmen, plus a Hotel Zone route launched in 2025), an airport taxi (expensive, priced at the counter), or a private transfer booked ahead. With Airport Transportation a private van for your whole group costs <strong>USD 44 to the Hotel Zone or downtown</strong>, <strong>USD 85 to Playa del Carmen</strong> and <strong>USD 160 to Tulum</strong>, one way.</p>"
 + upd('Cancún') +
 "<h2>Cancún Airport to your hotel at a glance</h2>"
 + tbl(['Option', 'Price (one way)', 'Where', 'Best for'], [
  ['ADO bus to downtown or Playa del Carmen', 'Bus fare per person (see ADO)', 'ADO counters outside arrivals, T2, T3, T4', 'Solo travelers, light bags'],
  ['ADO Hotel Zone bus (launched March 2025)', 'MXN 140 per person at launch', 'Terminals 2, 3 and 4; every 2 hours, 10:25–18:25 at launch', 'Hotel Zone on a budget'],
  ['Airport taxi', 'Set at the airport counter; often above USD 100 to the Hotel Zone', 'Counters inside the terminal', 'Last-minute rides'],
  ['Private transfer', 'From USD 44 per van (Hotel Zone, downtown)', 'Driver waits outside the arrivals exit', 'Families, groups, Riviera Maya']]) +
 "<h2>The \"shark tank\": what happens when you walk out</h2>"
 "<p>After customs you walk through a hall full of people offering transport, tours and \"free\" gifts. Many are timeshare sellers. You don't need to stop: if you booked a transfer, keep walking outside, where drivers wait with name signs under the terminal canopy. Your booking confirmation tells you exactly where your driver stands at your terminal.</p>"
 "<h2>ADO buses from Cancún Airport</h2>"
 "<p>ADO runs buses from Terminals 2, 3 and 4 to downtown Cancún and to Playa del Carmen; buy tickets at the ADO counters or on ADO's website. In March 2025 ADO and the airport operator ASUR also launched a bus to Plaza Fiesta in the Hotel Zone: <strong>MXN 140</strong>, every two hours from 10:25 to 18:25, about 40 minutes (check the current timetable, as launch schedules often change). Buses are comfortable but stop at the bus station, not at your hotel door.</p>"
 + FIG +
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Pass immigration (have your form or e-registration ready) and collect your bags.",
  "Go through customs; press the button if asked.",
  "Walk through the hall without stopping for offers.",
  "<strong>ADO:</strong> look for the ADO counter just outside arrivals.",
  "<strong>Private transfer:</strong> step outside and find your driver with your name sign at the meeting point in your confirmation."]) +
 "<h2>Prices to the main areas (private transfer)</h2>"
 + tbl(['Destination', 'Approx. distance', 'Private van, one way'], [
  ["<a href='/cancun-airport-to-cancun-hotel-zone/'>Cancún Hotel Zone</a>", 'about 20 km', 'USD 44'],
  ["<a href='/cancun-airport-to-cancun-downtown/'>Downtown Cancún</a>", 'about 20 km', 'USD 44'],
  ["<a href='/cancun-airport-to-isla-mujeres/'>Isla Mujeres ferry</a>", 'about 25 km', 'USD 54'],
  ["<a href='/cancun-airport-to-puerto-morelos/'>Puerto Morelos</a>", 'about 20 km', 'USD 60'],
  ["<a href='/cancun-airport-to-playa-mujeres/'>Playa Mujeres</a> / <a href='/cancun-airport-to-costa-mujeres/'>Costa Mujeres</a>", 'about 30–35 km', 'USD 64 / USD 74'],
  ["<a href='/cancun-airport-to-playa-del-carmen/'>Playa del Carmen</a>", 'about 55 km', 'USD 85'],
  ["<a href='/cancun-airport-to-cozumel/'>Cozumel ferry</a> / Playacar", 'about 60 km', 'USD 89'],
  ["<a href='/cancun-airport-to-puerto-aventuras/'>Puerto Aventuras</a>", 'about 85 km', 'USD 99'],
  ["<a href='/cancun-airport-to-akumal/'>Akumal</a>", 'about 100 km', 'USD 105'],
  ["<a href='/cancun-airport-to-tulum/'>Tulum</a>", 'about 120 km', 'USD 160 (Tulum Hotel Zone USD 180)'],
  ["<a href='/cancun-airport-to-holbox/'>Holbox ferry</a>", 'about 150 km', 'USD 255'],
  ["<a href='/cancun-airport-to-valladolid/'>Valladolid</a>", 'about 160 km', 'USD 305']]) +
 "<h2>What it costs for a family of four</h2>"
 "<p>To the Hotel Zone, four ADO tickets at MXN 140 come to MXN 560 (around USD 30, depending on the exchange rate), but only at set times and only to Plaza Fiesta. A private van is USD 44 for the whole family, door to door, with room for luggage and car seats. To Playa del Carmen or Tulum the difference is bigger: one van at USD 85 or USD 160, against four bus tickets plus a taxi from the bus station to the hotel.</p>"
 + LATE +
 "<h2>Going back to the airport</h2><p>Airlines advise arriving about 3 hours before an international flight. From the Hotel Zone allow about 30 minutes of driving; from Playa del Carmen about an hour; from Tulum about 1 hour 40 minutes. Book the return with your arrival (round trip) and the pickup time is set for you.</p>"
 "<p>See every zone and book on our <a href='/cancun-airport-transportation/'>Cancún Airport Transportation</a> page. Free cancellation up to 24 hours before pickup.</p>"
 + faq('Cancún Airport transportation', [
  ('How much is a private transfer from Cancún Airport to the Hotel Zone?', 'USD 44 one way for a private van for your group, on our live prices (December 2026).'),
  ('Is there a bus from Cancún Airport to the Hotel Zone?', 'Yes, since March 2025 ADO runs a bus from Terminals 2, 3 and 4 to Plaza Fiesta in the Hotel Zone; at launch it cost MXN 140 and ran every two hours from 10:25 to 18:25.'),
  ('What is the shark tank at Cancún Airport?', 'The hall after customs where people offer transport, tours and timeshare deals. If you have a booked transfer, walk straight outside to your driver.'),
  ('How much is a transfer from Cancún Airport to Tulum?', 'USD 160 one way for a private van to Tulum town, USD 180 to the Tulum Hotel Zone (December 2026).'),
  ('How far is Playa del Carmen from Cancún Airport?', 'About 55 km, usually 45 minutes to an hour by road.')]) +
 src([('Mexico News Daily: new Cancún airport–Hotel Zone bus (March 2025)', 'https://mexiconewsdaily.com/?p=453533')])
 )))

# ---------- Los Cabos ----------
P.append(dict(id=1645, old_att=6397,
 title='Los Cabos Airport (SJD) Private Transportation Guide',
 excerpt='How private transportation from Los Cabos Airport (SJD) works: official taxi prices, the timeshare "shark tank", Uber rules, and private vans from USD 79.',
 image=dict(filename='los-cabos-airport-sjd-private-transportation', alt='Road along the Los Cabos tourist corridor with the Sea of Cortez',
  prompt='Photorealistic wide photo of the coastal highway in Los Cabos, Mexico, desert hills and cactus on one side and the blue Sea of Cortez on the other, a white private van on the road, no text, no logos, no visible faces.'),
 inline=dict(filename='los-cabos-international-airport-arrivals', alt='Arrivals at Los Cabos International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> at Los Cabos International Airport (SJD), Uber and regular city taxis cannot pick up at the arrivals curb. Your choices are the official airport taxis and vans (zone prices; a 2026 estimate puts Cabo San Lucas at about USD 90–115), shared shuttles, or a private transfer booked ahead. With Airport Transportation a private van costs <strong>USD 79 to San José del Cabo</strong> and <strong>USD 93 to Cabo San Lucas</strong> for the whole group.</p>"
 + upd('Los Cabos') +
 "<h2>Los Cabos Airport transportation at a glance</h2>"
 + tbl(['Option', 'Price (one way)', 'Where', 'Best for'], [
  ['Official airport taxi / van', 'Zone fare at the kiosk (2026 estimates: San José USD 65–85, Corridor USD 75–95, Cabo San Lucas USD 90–115)', 'Kiosks outside Terminal 2', 'Walk-up rides'],
  ['Shared shuttle', 'Per person, several hotel stops', 'Pre-booked', 'Solo travelers'],
  ['Uber / city taxi', 'Not allowed at the arrivals curb', '—', '—'],
  ['Private transfer', 'From USD 79 per van', 'Driver waits outside arrivals', 'Families, groups, villas']]) +
 "<h2>The \"shark tank\" at SJD</h2>"
 "<p>Between baggage claim and the exit you pass a hallway of people in airport-style uniforms offering taxis, tours and gifts. Most are selling timeshare presentations. You don't need to stop. If you booked a transfer, walk straight outside, where companies wait under the canopy with name signs.</p>"
 "<h2>Official airport taxis</h2>"
 "<p>Official taxis and vans sell rides at kiosks marked \"Taxis\" or \"Transportación Terrestre\" outside Terminal 2. You pay at the window (bring cash in dollars or pesos in case the card reader fails) and a dispatcher walks you to your vehicle. Prices go by zone; The Cabo Sun's 2026 guide estimates USD 65–85 to San José del Cabo, USD 75–95 to the Tourist Corridor and USD 90–115 to Cabo San Lucas.</p>"
 + FIG +
 "<h2>What to look for in a private transfer</h2><ul>"
 "<li><strong>A fixed price per vehicle,</strong> not per person, confirmed before you fly.</li>"
 "<li><strong>Flight tracking,</strong> so the driver waits if you land late.</li>"
 "<li><strong>A clear meeting point</strong> outside arrivals, and a phone or WhatsApp number for the day.</li>"
 "<li><strong>Licensed, insured vehicles</strong> with seat belts for everyone and car seats on request.</li>"
 "<li><strong>Free cancellation</strong> and the option to book the return at the same time.</li></ul>"
 "<p>Every company on Airport Transportation is a local, licensed operator; you see the vehicle type and the total price before you pay.</p>"
 "<h2>Prices to the main areas (private van, one way)</h2>"
 + tbl(['Destination', 'Approx. distance', 'Price'], [
  ["<a href='/cabo-airport-to-san-jose-del-cabo/'>San José del Cabo</a>", 'about 13 km', 'USD 79'],
  ["<a href='/cabo-airport-to-tourist-corridor/'>Tourist Corridor</a> and Puerto Los Cabos", 'about 20–35 km', 'USD 86'],
  ['San José Hotel Zone', 'about 15 km', 'USD 90'],
  ["<a href='/cabo-airport-to-cabo-san-lucas/'>Cabo San Lucas</a>", 'about 48 km', 'USD 93'],
  ["<a href='/cabo-airport-to-pacific-side/'>Pacific side</a>", 'about 55 km', 'USD 100'],
  ['Diamante and Quivira', 'about 55 km', 'USD 107'],
  ["<a href='/cabo-airport-to-east-cape/'>East Cape</a> (Costa Palma, La Ribera, Buena Vista, Los Barriles)", 'about 50–100 km', 'USD 186'],
  ["<a href='/cabo-airport-to-todos-santos/'>Todos Santos</a>", 'about 110 km', 'USD 200'],
  ["<a href='/cabo-airport-to-la-paz/'>La Paz</a>", 'about 180 km', 'USD 271']]) +
 "<h2>What it costs for a family of four</h2><p>To Cabo San Lucas, an official taxi or van runs about USD 90–115 by the 2026 estimate; our private van is USD 93 with flight tracking and a meeting point outside. Shared shuttles charge per person and stop at several hotels, so for four people they rarely save money.</p>"
 + LATE +
 "<h2>Going back to the airport</h2><p>Allow about 3 hours before an international flight. From Cabo San Lucas the drive is about 40 minutes; from the Pacific side or Todos Santos plan well over an hour.</p>"
 "<p>See every zone and book on our <a href='/cabo-airport-transportation/'>Cabo Airport Transportation</a> page.</p>"
 + faq('Los Cabos Airport transportation', [
  ('Can I take an Uber from Los Cabos Airport?', 'Uber and regular city taxis are not allowed to pick up at the arrivals curb; use the official airport taxis or a pre-booked transfer.'),
  ('How much is a taxi from SJD to Cabo San Lucas?', 'Official airport taxis charge by zone; a 2026 estimate puts Cabo San Lucas at about USD 90–115. Our private van is USD 93.'),
  ('What is the shark tank at Los Cabos Airport?', 'The hallway before the exit where people offer transport and timeshare deals. Walk straight outside if you have a booked transfer.'),
  ('How far is Cabo San Lucas from the airport?', 'About 48 km, usually 40 to 50 minutes.'),
  ('Do you go to Todos Santos and La Paz?', 'Yes: USD 200 to Todos Santos and USD 271 to La Paz for a private van, one way (December 2026).')]) +
 src([('The Cabo Sun: Official taxis at Los Cabos Airport, 2026 guide', 'https://thecabosun.com/can-you-take-an-official-taxi-from-the-los-cabos-airport-your-2026-guide/')])
 )))

# ---------- Nickelodeon Punta Cana ----------
P.append(dict(id=1535, old_att=5934,
 title='Nickelodeon Resort Punta Cana: Guide and Airport Transfers',
 excerpt='Nickelodeon Hotels & Resorts Punta Cana in Uvero Alto: Aqua Nick, suites, kids club, how far it is from the airport and private transfers from USD 55.',
 image=dict(filename='nickelodeon-resort-punta-cana-uvero-alto-transfer', alt='Family resort pools and beach in Uvero Alto, Punta Cana',
  prompt='Photorealistic wide photo of a colorful family beach resort with a lazy river, waterslides and palm trees on a white-sand Caribbean beach in Uvero Alto, Dominican Republic, no characters, no text, no logos, no visible faces.'),
 inline=dict(filename='punta-cana-airport-family-arrival', alt='Family arriving for a holiday in Punta Cana'),
 content=(
 "<p><strong>Quick answer:</strong> Nickelodeon Hotels &amp; Resorts Punta Cana is in <strong>Uvero Alto</strong>, on the quiet northern coast of the Punta Cana area, about <strong>45 minutes by road</strong> from Punta Cana International Airport (PUJ). The resort does not include airport transfers. A private car with Airport Transportation costs <strong>USD 55</strong> (sedan) or <strong>USD 70</strong> (minivan) one way.</p>"
 + upd('Punta Cana') +
 "<h2>The resort in brief</h2><ul>"
 "<li><strong>Location:</strong> Uvero Alto, a developing beach area with nothing much within walking distance, so you stay on the resort or take tours.</li>"
 "<li><strong>Aqua Nick:</strong> the water park at the heart of the resort, with slides, water features, connected pools and a snack bar.</li>"
 "<li><strong>Rooms:</strong> 208 rooms and suites, including Nest Suites (king bed for parents, pull-out for kids), Swim-Up Suites on the lazy river, Plunge Pool Suites and a SpongeBob-themed villa that sleeps six.</li>"
 "<li><strong>For kids:</strong> the Just Kidding kids' club, character meet-and-greets, shows, and baby gear such as cribs, strollers and gates.</li></ul>"
 + FIG +
 "<h2>Getting there from Punta Cana Airport</h2>"
 + tbl(['Option', 'Price (one way)', 'Notes'], [
  ['Private sedan', 'USD 55', 'Up to 3 passengers with normal luggage'],
  ['Private minivan', 'USD 70', 'Families of 4–7, strollers, car seats'],
  ['Airport taxi', 'Set at the taxi stand', 'No car seats'],
  ['Shared shuttle', 'Per person', 'Several hotel stops; long for small kids']]) +
 "<h2>From your gate to the car, step by step</h2>" + steps([
  "Collect your bags and pass customs.",
  "Walk out of the arrivals building; ignore offers inside.",
  "Your driver waits outside with your name sign at the meeting point in your confirmation.",
  "Car seats you requested are already fitted. The drive north to Uvero Alto takes about 45 minutes."]) +
 "<h2>What it costs for a family of four</h2><p>A minivan for the family is USD 70 one way or USD 140 round trip, with room for suitcases and a stroller. Shared shuttles charge per person and stop at other resorts on the way, which adds time with tired children.</p>"
 + LATE +
 "<h2>Nearby: other resorts and trips</h2><p>Uvero Alto is close to <a href='/punta-cana-airport-to-arena-gorda-macao/'>Macao and Arena Gorda</a> (from USD 35 sedan) and to <a href='/punta-cana-airport-to-miches/'>Miches</a> further north (USD 110). For Bávaro and Cap Cana, see our <a href='/punta-cana-airport-transportation/'>Punta Cana Airport Transportation</a> page.</p>"
 + faq('Nickelodeon Punta Cana', [
  ('How far is Nickelodeon Punta Cana from the airport?', 'About 45 minutes by road; the resort is in Uvero Alto, north of Bávaro.'),
  ('Does Nickelodeon Punta Cana include airport transfers?', 'No. You arrange your own; our private car costs USD 55 (sedan) or USD 70 (minivan) one way.'),
  ('Can I get car seats for the transfer?', 'Yes, add them when you book a private transfer.'),
  ('What is Aqua Nick?', 'The resort’s water park, with slides, water features and connected pools.'),
  ('Can I book the ride back to the airport?', 'Yes, book a round trip on our Punta Cana Airport Transportation page.')]) +
 src([('Oyster: Nickelodeon Hotels & Resorts Punta Cana review', 'https://www.oyster.com/dominican-republic/hotels/nickelodeon-hotels-and-resorts-punta-cana/')])
 )))

# ---------- Direct flights PUJ ----------
P.append(dict(id=1390, old_att=4622,
 title='Direct Flights to Punta Cana (PUJ): Airlines and Routes',
 excerpt='Punta Cana International Airport (PUJ) is the Caribbean’s main tourism hub: who flies there nonstop, new routes, and how to get from the airport to your hotel.',
 image=dict(filename='direct-flights-to-punta-cana-airport-puj', alt='Plane approaching Punta Cana over the Caribbean coast',
  prompt='Photorealistic wide photo of a passenger jet on final approach over a palm-lined Caribbean coastline near Punta Cana, Dominican Republic, turquoise sea, no airline logos readable, no text.'),
 inline=dict(filename='punta-cana-international-airport-terminal', alt='Punta Cana International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Punta Cana International Airport (PUJ) handled about <strong>7.8 million passengers</strong> in its latest full year and is the Caribbean's main tourism gateway, with nonstop flights from dozens of cities in the United States, Canada, Europe and Latin America. Routes change every season, so always check the airline's schedule; here is how the network looks and how to get from the airport to your hotel.</p>"
 + upd('Punta Cana') +
 "<h2>Who flies nonstop to Punta Cana</h2><ul>"
 "<li><strong>United States:</strong> the big US airlines fly from their hubs, with many extra winter routes. American Airlines, for example, added Saturday flights from Indianapolis, Nashville, Pittsburgh and Raleigh–Durham through April 2026.</li>"
 "<li><strong>Canada:</strong> heavy winter service from Toronto, Montréal and other cities, largely by leisure airlines and tour operators.</li>"
 "<li><strong>Europe:</strong> flights from Spain, France, the United Kingdom, Germany and other countries, many operated by leisure carriers.</li>"
 "<li><strong>Latin America:</strong> growing links, for example JetSMART's new flights from Medellín and Cali, three times a week each.</li></ul>"
 "<p>Seasonal routes start and stop with winter, and charter flights come and go with tour operators. Search your departure city on your airline's site or a flight-route map before planning.</p>"
 + FIG +
 "<h2>When you land: getting to your hotel</h2>"
 + tbl(['Area', 'Private sedan, one way', 'Private minivan'], [
  ["<a href='/punta-cana-airport-to-punta-cana-village/'>Punta Cana Village &amp; Puntacana Resort</a>", 'USD 35', 'USD 40'],
  ["<a href='/punta-cana-airport-to-cap-cana/'>Cap Cana</a>", 'USD 35', 'USD 40'],
  ["<a href='/punta-cana-airport-to-bavaro/'>Bávaro</a>", 'USD 35', 'USD 40'],
  ["<a href='/punta-cana-airport-to-cabeza-de-toro/'>Cabeza de Toro &amp; Cabo Engaño</a>", 'USD 35', 'USD 40'],
  ["<a href='/punta-cana-airport-to-arena-gorda-macao/'>Arena Gorda / Macao</a>", 'USD 35 / USD 55', 'USD 40 / USD 70'],
  ["<a href='/punta-cana-airport-to-uvero-alto/'>Uvero Alto</a>", 'USD 55', 'USD 70'],
  ["<a href='/punta-cana-airport-to-bayahibe/'>Bayahibe</a>", 'USD 100', 'USD 120'],
  ["<a href='/punta-cana-airport-to-la-romana/'>La Romana</a>", 'USD 130', 'USD 160'],
  ["<a href='/punta-cana-airport-to-santo-domingo/'>Santo Domingo</a>", 'USD 240', 'USD 300']]) +
 "<h2>Arrival tips</h2><ul>"
 "<li>Fill in the Dominican Republic's online entry and exit form (e-ticket) before you fly and keep the QR code on your phone.</li>"
 "<li>After customs, walk out of the open-air terminal; drivers with name signs wait outside.</li>"
 "<li>Bring some small US dollar bills for tips; most resorts and drivers accept them.</li></ul>"
 + LATE +
 "<p>Book your ride on our <a href='/punta-cana-airport-transportation/'>Punta Cana Airport Transportation</a> page; prices are per vehicle with free cancellation up to 24 hours before pickup.</p>"
 + faq('Flights to Punta Cana', [
  ('How many passengers does Punta Cana Airport handle?', 'About 7.8 million in its latest full year, which makes it the Caribbean’s main tourism hub.'),
  ('Which new routes start in 2026?', 'Recent additions include American Airlines’ Saturday flights from Indianapolis, Nashville, Pittsburgh and Raleigh–Durham through April 2026, and JetSMART flights from Medellín and Cali.'),
  ('How far is Bávaro from Punta Cana Airport?', 'About 20–30 minutes by road; a private sedan costs from USD 35 one way.'),
  ('Do I need to fill in a form to enter the Dominican Republic?', 'Yes, the online e-ticket for entry and exit; keep the QR code on your phone.'),
  ('Can I book a transfer from PUJ to Santo Domingo?', 'Yes, from USD 240 per sedan one way.')]) +
 src([('Routes Online: Punta Cana Airport new routes and passenger figures', 'https://www.routesonline.com/airports/8756/punta-cana-international-airport/news/299665647/punta-cana-airport-strengthens-its-regional-leadership-with-new-routes-and-greater-international-connectivity')])
 )))

# ---------- Canapolis ----------
P.append(dict(id=1538, old_att=5949,
 title='Canapolis Water Park, Cap Cana: What to Know',
 excerpt='Canapolis is the beachfront water park at Hyatt Ziva Cap Cana on Juanillo Beach: slides, lazy river, height rules, hours, and getting there from Punta Cana Airport.',
 image=dict(filename='canapolis-water-park-cap-cana-juanillo', alt='Beachfront water park slides and lazy river in Cap Cana',
  prompt='Photorealistic wide photo of a beachfront resort water park with colorful slides and a lazy river next to a white-sand Caribbean beach with palm trees in Cap Cana, Dominican Republic, no text, no logos, no visible faces.'),
 inline=dict(filename='cap-cana-resort-water-park-family', alt='Family resort water park in Cap Cana, Dominican Republic'),
 content=(
 "<p><strong>Quick answer:</strong> Canapolis is the water park of <strong>Hyatt Ziva Cap Cana</strong>, by the shore of <strong>Juanillo Beach</strong> in Cap Cana, about 15–20 minutes from Punta Cana Airport. It has big slides, a lazy river with a grotto cascade and water cannons; the big slides have a <strong>minimum height of 1.20 m (3.94 ft)</strong>. It is a resort amenity, so access is through a stay or a day pass when the resort sells one.</p>"
 + upd('Punta Cana') +
 "<h2>What is at Canapolis</h2><ul>"
 "<li>Five slides, including big slides for older kids and adults.</li>"
 "<li>A lazy river with a cascading grotto.</li>"
 "<li>Water cannons and splash areas for younger children.</li>"
 "<li>Fitness classes in the water, such as aqua-cycling.</li></ul>"
 "<p>Listings give opening hours of about 8:00 to 17:00. Children need to be at least 1.20 m tall for the big slides; smaller kids use the splash areas.</p>"
 + FIG +
 "<h2>Who can use it</h2><p>Canapolis belongs to Hyatt Ziva Cap Cana and is part of the resort's pools for its guests. Non-guests sometimes buy all-inclusive day passes through day-pass sites; availability and what the pass includes change, so confirm with the resort before you go.</p>"
 "<h2>Getting there from Punta Cana Airport</h2>"
 + tbl(['Option', 'Price (one way)', 'Notes'], [
  ["Private sedan to <a href='/punta-cana-airport-to-cap-cana/'>Cap Cana</a>", 'USD 35', 'Up to 3 passengers'],
  ['Private minivan to Cap Cana', 'USD 40', 'Families and groups'],
  ['Airport taxi', 'Set at the taxi stand', 'No car seats']]) +
 "<p>Cap Cana is a gated community; tell your driver the resort name and the guard at the entrance waves you through to the hotel.</p>"
 + LATE +
 "<h2>More in Cap Cana</h2><p>Juanillo Beach is one of the calmest, whitest beaches in the area, and Scape Park, with the Hoyo Azul cenote, is a short drive away. See prices for the whole area on our <a href='/punta-cana-airport-transportation/'>Punta Cana Airport Transportation</a> page.</p>"
 + faq('Canapolis Water Park', [
  ('Where is Canapolis water park?', 'At Hyatt Ziva Cap Cana, by Juanillo Beach in Cap Cana, Dominican Republic.'),
  ('What is the height requirement for the slides?', 'A minimum of 1.20 m (3.94 ft) for the big slides.'),
  ('Can non-guests visit Canapolis?', 'Only with a day pass when the resort offers one; confirm with the resort first.'),
  ('How far is Cap Cana from Punta Cana Airport?', 'About 15–20 minutes by road; a private sedan costs from USD 35 one way.'),
  ('What are Canapolis opening hours?', 'Listings show about 8:00 to 17:00 daily; check with the resort.')]) +
 src([('Hyatt Ziva Cap Cana: area attractions and pools', 'https://www.hyatt.com/en-US/hotel/dominican-republic/hyatt-ziva-cap-cana/pujif/area-attractions'),
      ('Hopsa: Canapolis Water Park', 'https://hopsa.io/en/attractions/dominikana,parki-wodne,canapolis-water-park-5c2978ccde')])
 )))

# ---------- Scape Park ----------
P.append(dict(id=1542, old_att=5970,
 title='Scape Park Cap Cana and Hoyo Azul: Visitor Guide',
 excerpt='Scape Park in Cap Cana, home of the Hoyo Azul cenote: what you can do, how to plan the day and how to get there from Punta Cana Airport and Bávaro.',
 image=dict(filename='scape-park-cap-cana-hoyo-azul-cenote', alt='Turquoise Hoyo Azul cenote under a limestone cliff in Cap Cana',
  prompt='Photorealistic wide photo of a turquoise freshwater cenote at the foot of a tall limestone cliff covered in tropical vegetation in Cap Cana, Dominican Republic, no text, no logos, no visible faces.'),
 inline=dict(filename='scape-park-cap-cana-adventure', alt='Jungle trail at Scape Park, Cap Cana'),
 content=(
 "<p><strong>Quick answer:</strong> Scape Park is an eco-adventure park inside Cap Cana, best known for <strong>Hoyo Azul</strong>, a turquoise cenote at the foot of a limestone cliff. Plan a full or half day, buy tickets in advance (packages with lunch and transport are common), and allow about 15–20 minutes by road from Punta Cana Airport or 30–40 minutes from Bávaro.</p>"
 + upd('Punta Cana') +
 "<h2>What you can do at Scape Park</h2><ul>"
 "<li><strong>Hoyo Azul:</strong> swim in the cenote after a short jungle walk.</li>"
 "<li><strong>Ziplines</strong> over the forest canopy.</li>"
 "<li><strong>Caves and trails</strong> through native forest.</li>"
 "<li>Packages that combine activities, often with lunch.</li></ul>"
 "<p>Packages, prices and opening hours change by season; book on the park's official site or a trusted tour seller and check what is included.</p>"
 + FIG +
 "<h2>Planning your visit</h2><ul>"
 "<li>Go early: the cenote is calmer and cooler in the morning.</li>"
 "<li>Wear water shoes and bring a towel, reef-safe sunscreen and a waterproof phone case.</li>"
 "<li>Kids enjoy the cenote and trails; ziplines have age and weight rules.</li></ul>"
 "<h2>Getting there</h2>"
 + tbl(['From', 'Private ride', 'Notes'], [
  ["Punta Cana Airport (arrival day)", "<a href='/punta-cana-airport-to-cap-cana/'>Cap Cana</a> sedan from USD 35", 'Drop your bags at the hotel first'],
  ['Bávaro and Punta Cana hotels', 'Ask your hotel desk or a park package with pickup', 'Many packages include hotel pickup'],
  ['Cap Cana hotels', 'Short taxi ride inside Cap Cana', 'Gated community']]) +
 "<h2>Arriving in Punta Cana?</h2><p>Book your airport transfer to Cap Cana, Bávaro or anywhere in the area on our <a href='/punta-cana-airport-transportation/'>Punta Cana Airport Transportation</a> page, from USD 35 per vehicle.</p>"
 + faq('Scape Park Cap Cana', [
  ('What is Hoyo Azul?', 'A turquoise cenote at the foot of a limestone cliff inside Scape Park, Cap Cana.'),
  ('How far is Scape Park from Punta Cana Airport?', 'About 15–20 minutes by road.'),
  ('Do I need to book Scape Park in advance?', 'It is best to, especially in high season; packages often include lunch and hotel pickup.'),
  ('Is Scape Park good for kids?', 'Yes for the cenote and trails; ziplines have age and weight limits.'),
  ('How do I get from the airport to Cap Cana?', 'A private sedan costs from USD 35 one way, a minivan from USD 40 (December 2026).')]) +
 src([('Go Dominican Republic (official tourism site): Scape Park', 'https://www.godominicanrepublic.com/que-hacer/scape-park'), ('Hyatt Ziva Cap Cana: area attractions', 'https://www.hyatt.com/en-US/hotel/dominican-republic/hyatt-ziva-cap-cana/pujif/area-attractions')])
 )))

# ---------- Sunset spots ----------
P.append(dict(id=1560, old_att=6148,
 title='Sunrise or Sunset in Punta Cana: Where to Watch',
 excerpt='Punta Cana’s beaches face east, so sunrise steals the show; here is where to watch it, the best spots for sunset, and how to get around from your hotel.',
 image=dict(filename='punta-cana-sunrise-beach-palm-trees', alt='Sunrise over a palm-lined beach in Punta Cana',
  prompt='Photorealistic wide photo of sunrise over the Atlantic on a palm-lined white-sand beach in Punta Cana, Dominican Republic, golden light, calm sea, no text, no logos, no people.'),
 inline=dict(filename='punta-cana-golden-hour-coast', alt='Golden hour on the Punta Cana coast'),
 content=(
 "<p><strong>Quick answer:</strong> most Punta Cana and Bávaro beaches face <strong>east</strong>, toward the Atlantic, so the sun rises over the sea and sets behind the hotels. For the classic sun-over-the-water moment, get up for <strong>sunrise</strong> on any east-facing beach. For sunset, head to a spot facing west or with open views inland, such as a rooftop, the Cap Cana marina area or a boat trip.</p>"
 + upd() +
 "<h2>Why sunrise wins in Punta Cana</h2><p>The coast from Uvero Alto down to Cap Cana looks out over the Atlantic to the east. That means the sun comes up straight out of the sea, while in the evening the light fades behind the resorts and palms. In winter the sun rises roughly between 6:30 and 7:00; in summer, earlier.</p>"
 "<h2>Best places for sunrise</h2><ul>"
 "<li><strong>Bávaro and Arena Gorda beaches:</strong> long open beaches, easy from most resorts.</li>"
 "<li><strong>Juanillo Beach, Cap Cana:</strong> calm water and white sand, beautiful at first light.</li>"
 "<li><strong>Macao Beach:</strong> wilder, with waves and cliffs, worth the short drive.</li>"
 "<li><strong>Cabeza de Toro:</strong> quieter, with fishing boats on the shore.</li></ul>"
 + FIG +
 "<h2>Where to catch the sunset</h2><ul>"
 "<li><strong>Rooftops and hotel terraces</strong> facing west.</li>"
 "<li><strong>The Cap Cana marina area,</strong> with restaurants and open views.</li>"
 "<li><strong>A catamaran or boat trip:</strong> once offshore, you see the sun set over the land.</li>"
 "<li><strong>Bayahibe and La Romana,</strong> on the southern coast, where some beaches look west across the sea.</li></ul>"
 "<h2>Getting around</h2>"
 + tbl(['From Punta Cana Airport to', 'Private sedan, one way'], [
  ["<a href='/punta-cana-airport-to-bavaro/'>Bávaro</a>", 'USD 35'],
  ["<a href='/punta-cana-airport-to-cap-cana/'>Cap Cana</a>", 'USD 35'],
  ["<a href='/punta-cana-airport-to-arena-gorda-macao/'>Macao</a>", 'USD 55'],
  ["<a href='/punta-cana-airport-to-bayahibe/'>Bayahibe</a>", 'USD 100']]) +
 "<p>Book on our <a href='/punta-cana-airport-transportation/'>Punta Cana Airport Transportation</a> page.</p>"
 + faq('Sunrise and sunset in Punta Cana', [
  ('Can you see the sunset over the ocean in Punta Cana?', 'Not from most beaches: they face east, so the sun sets behind the land. Sunrise is over the sea.'),
  ('What time is sunrise in Punta Cana?', 'Roughly 6:30 to 7:00 in winter and earlier in summer.'),
  ('Where is the best sunrise in Punta Cana?', 'Any open east-facing beach, such as Bávaro, Arena Gorda, Juanillo or Macao.'),
  ('Where can I watch the sunset?', 'From a west-facing rooftop or terrace, the Cap Cana marina area, or a boat trip offshore.'),
  ('How far is Bayahibe from Punta Cana Airport?', 'About an hour and a quarter; a private sedan costs USD 100 one way.')]) +
 src([('Lopesan: What time does the sun rise in Punta Cana', 'https://www.lopesan.com/blog/en/sunrise-in-punta-cana/')])
 )))

# ---------- JFK name ----------
P.append(dict(id=1653, old_att=7012,
 title='How JFK Airport Got Its Name: From Idlewild to Kennedy',
 excerpt='JFK opened in 1948 as New York International Airport (nicknamed Idlewild) and was renamed for John F. Kennedy on 24 December 1963. The story, and getting into Manhattan.',
 image=dict(filename='jfk-airport-history-idlewild-to-kennedy', alt='Midcentury airport terminal architecture inspired by 1960s JFK',
  prompt='Photorealistic wide photo of a sweeping 1960s jet-age airport terminal building with curved concrete wings at dusk, vintage style, no text, no logos, no airline names, no visible faces.'),
 inline=dict(filename='jfk-international-airport-new-york', alt='John F. Kennedy International Airport, New York'),
 content=(
 "<p><strong>Quick answer:</strong> the airport opened on <strong>31 July 1948</strong> as <strong>New York International Airport</strong>. Everyone called it <strong>Idlewild</strong>, after the golf course it was built on, but that was never its official name. On <strong>24 December 1963</strong>, a month after President John F. Kennedy was assassinated, it was renamed John F. Kennedy International Airport.</p>"
 + upd('JFK') +
 "<h2>Idlewild: the nickname that stuck</h2><p>The airport was built in Queens on land that included the Idlewild golf course, and the name followed it. The Port Authority's long-time executive director, Austin Tobin, disliked the nickname, but New Yorkers kept using it for fifteen years.</p>"
 "<h2>Opening day, 1948</h2><p>The first regularly scheduled airliner, a Peruvian International Airways DC-4 from Santiago, Chile, landed on 9 July 1948. At the dedication on 31 July, in an election year, President Harry S. Truman and his challenger Thomas E. Dewey shook hands, and more than 900 aircraft flew overhead, then the largest peacetime display of air power in one place in US history.</p>"
 + FIG +
 "<h2>The renaming, 24 December 1963</h2><p>After President Kennedy's assassination on 22 November 1963, the airport was renamed in his honor on Christmas Eve. The IATA code changed from IDL to JFK, the three letters travelers use today.</p>"
 "<h2>JFK moments worth knowing</h2><ul>"
 "<li><strong>1964:</strong> the Beatles landed at JFK on their first trip to America.</li>"
 "<li><strong>1978:</strong> the Lufthansa cargo heist, later shown in the film <em>Goodfellas</em>.</li>"
 "<li><strong>2003:</strong> AirTrain JFK opened on 17 December, linking the terminals with the subway and the Long Island Rail Road.</li></ul>"
 "<h2>Getting from JFK into the city today</h2>"
 + tbl(['Option', 'Price', 'Notes'], [
  ['AirTrain + subway', 'USD 8.75 + USD 3 per person', 'Cheapest, with stairs and transfers'],
  ['Yellow cab to Manhattan', 'USD 70 flat fare plus surcharges, tolls and tip', 'From the official taxi line'],
  ['Private car to Manhattan', 'From USD 135 per sedan, USD 145 per SUV', "Fixed price; see our <a href='/jfk-airport-transportation/'>JFK page</a>"],
  ['Private car to Brooklyn', 'From USD 105 per sedan', 'Door to door']]) +
 faq('JFK Airport history', [
  ('What was JFK Airport called before?', 'Officially New York International Airport; it was nicknamed Idlewild.'),
  ('When was JFK Airport renamed?', 'On 24 December 1963, a month after President Kennedy’s assassination.'),
  ('When did JFK Airport open?', 'It was dedicated on 31 July 1948; the first scheduled airliner landed on 9 July 1948.'),
  ('Why was it called Idlewild?', 'It was built on land that included the Idlewild golf course in Queens.'),
  ('How much is a private car from JFK to Manhattan?', 'From USD 135 per sedan one way with Airport Transportation (December 2026).')]) +
 src([('Port Authority of NY & NJ: JFK, things you probably didn’t know', 'https://portfolio.panynj.gov/2015/12/15/jfk-five-things-ok-technically-six-things-you-probably-didnt-know-about-john-f-kennedy-international-airport/'), ('Trvlogue: JFK to Manhattan transportation guide 2026 (fares)', 'https://www.trvlogue.com/en/jfk-manhattan-transportation-guide')])
 )))

# ---------- Bordeaux ----------
P.append(dict(id=1637, old_att=5993,
 title='Bordeaux Airport to the City: Tram F, Taxi and Transfers',
 excerpt='Bordeaux-Mérignac Airport (BOD) to the city: the new tram line F for €1.90, taxis, and private cars to the centre from USD 60 and to Saint-Émilion and Arcachon.',
 image=dict(filename='bordeaux-airport-bod-to-bordeaux-city-centre', alt='Place de la Bourse and the Garonne in Bordeaux',
  prompt='Photorealistic wide photo of Bordeaux, France: the Place de la Bourse and the Garonne riverfront at golden hour, a dark sedan on the quay road, no text, no logos, no visible faces.'),
 inline=dict(filename='bordeaux-merignac-airport-transport', alt='Bordeaux-Mérignac Airport'),
 content=(
 "<p><strong>Quick answer:</strong> since 6 December 2025, <strong>tram line F</strong> connects Bordeaux-Mérignac Airport (BOD) with the city: <strong>€1.90</strong>, about 35 minutes to Hôtel de Ville and 45 minutes to Saint-Jean station, every 10 minutes on weekdays. Taxis wait outside the terminals, and a private car with Airport Transportation costs <strong>USD 60 to the city centre</strong> and USD 69 to Saint-Jean station.</p>"
 + upd('Bordeaux') +
 "<h2>Bordeaux Airport to the city at a glance</h2>"
 + tbl(['Option', 'Price (one way)', 'Where', 'Best for'], [
  ['Tram line F', '€1.90 (10 trips €15.70)', 'Stop in front of the express car park near Hall B', 'Solo travelers, light bags'],
  ['Taxi', 'Metered', 'Taxi rank outside the halls', 'Walk-up rides'],
  ['Private transfer', 'From USD 60 per sedan', 'Driver meets you in arrivals', 'Families, wine country, Arcachon']]) +
 "<h2>Tram line F</h2><p>Tram F runs from the airport past Pellegrin Hospital and Hôtel de Ville to Bordeaux Saint-Jean station: about <strong>35 minutes to Hôtel de Ville</strong> and <strong>45 minutes to Saint-Jean</strong>. Trams come every 10 minutes on weekdays and Saturdays, every 15 minutes on Sundays, from about 5 am to midnight (until 1 am on Thursdays, Fridays and Saturdays). Buy tickets at the press shop, the machines near the stop in front of Hall B, or in the TBM app.</p>"
 + FIG +
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags in Hall A, B or Billi.",
  "<strong>Tram F:</strong> walk to the stop in front of the express car park near Hall B and buy a ticket first.",
  "<strong>Taxi:</strong> follow the taxi signs outside the halls.",
  "<strong>Private transfer:</strong> your driver meets you in the arrivals hall with a name sign."]) +
 "<h2>Prices to the main areas (private transfer, one way)</h2>"
 + tbl(['Destination', 'Approx. distance', 'Sedan', 'Minivan'], [
  ["<a href='/bordeaux-airport-to-bordeaux-city-centre/'>Bordeaux city centre</a>", 'about 12 km', 'USD 60', 'USD 97'],
  ["<a href='/bordeaux-airport-to-bordeaux-saint-jean-station/'>Saint-Jean station</a>", 'about 14 km', 'USD 69', 'USD 97'],
  ["<a href='/bordeaux-airport-to-margaux-medoc/'>Margaux &amp; Médoc</a>", 'about 30–50 km', 'USD 97', '—'],
  ["<a href='/bordeaux-airport-to-saint-emilion/'>Saint-Émilion</a>", 'about 50 km', 'USD 165', 'USD 174'],
  ["<a href='/bordeaux-airport-to-arcachon/'>Arcachon</a>", 'about 60 km', 'USD 165', 'USD 200'],
  ["<a href='/bordeaux-airport-to-cap-ferret/'>Cap Ferret</a>", 'about 70 km', 'USD 179', 'USD 303']]) +
 "<h2>What it costs for a family of four</h2><p>Four tram tickets cost €7.60 to the centre, but with suitcases you then walk or take a taxi from the stop. A private sedan to the centre is USD 60 for the car; a minivan for bigger luggage is USD 97. For Saint-Émilion, the Médoc chateaux, Arcachon or Cap Ferret, a fixed price for the vehicle beats a long taxi meter.</p>"
 + LATE +
 "<h2>Going back to the airport</h2><p>Allow about 2 hours before a flight within Europe and 3 hours for long-haul. From the centre, tram F takes about 35 minutes; by car, 20–40 minutes depending on traffic on the ring road.</p>"
 "<p>Book on our <a href='/bordeaux-airport-transportation/'>Bordeaux Airport Transportation</a> page.</p>"
 + faq('Bordeaux Airport transportation', [
  ('Is there a tram from Bordeaux Airport?', 'Yes. Since 6 December 2025 tram line F runs from the airport to Hôtel de Ville (about 35 minutes) and Saint-Jean station (about 45 minutes) for €1.90.'),
  ('Where is the tram stop at Bordeaux Airport?', 'In front of the express car park near Hall B.'),
  ('How much is a private car from Bordeaux Airport to the city centre?', 'USD 60 per sedan, one way (December 2026).'),
  ('How far is Saint-Émilion from Bordeaux Airport?', 'About 50 km; a private sedan costs USD 165.'),
  ('Can I go from Bordeaux Airport to Arcachon or Cap Ferret?', 'Yes, from USD 165 to Arcachon and USD 179 to Cap Ferret per sedan.')]) +
 src([('Bordeaux-Mérignac Airport: tram line F', 'https://www.bordeaux.aeroport.fr/en/node/2701')])
 )))

# ---------- Indianapolis ----------
P.append(dict(id=1249, old_att=3400,
 title='Indianapolis Airport (IND) to Downtown: Bus, Taxi, Car',
 excerpt='Getting from Indianapolis International Airport (IND) to downtown, the Convention Center and Lucas Oil Stadium: IndyGo Route 8, taxis, rideshares and private cars.',
 image=dict(filename='indianapolis-airport-ind-to-downtown-indianapolis', alt='Downtown Indianapolis skyline at dusk',
  prompt='Photorealistic wide photo of the downtown Indianapolis, Indiana skyline at dusk with the Soldiers and Sailors Monument area lit up, a dark sedan on a downtown street, no text, no logos, no visible faces.'),
 inline=dict(filename='indianapolis-international-airport-arrival', alt='Indianapolis International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Indianapolis International Airport (IND) is about 15 miles southwest of downtown. <strong>IndyGo Route 8 (Washington)</strong> runs from the airport to downtown as a regular city bus (an all-day IndyGo pass costs $6). Taxis and rideshares take about 20 minutes, and a private car booked ahead meets you inside with a fixed price for the whole vehicle.</p>"
 + upd() +
 "<h2>IND to downtown Indianapolis at a glance</h2>"
 + tbl(['Option', 'Price (one way)', 'Best for'], [
  ['IndyGo Route 8 (Washington)', 'IndyGo fare ($6 all-day pass)', 'Solo travelers, light bags'],
  ['Taxi', 'Metered fare', 'Walk-up rides'],
  ['Uber / Lyft', 'App price', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Families, groups, race and convention weeks']]) +
 "<h2>IndyGo Route 8</h2><p>Route 8 is a regular, non-express bus between the airport and downtown along Washington Street. It is the cheapest option but stops often; check times in the IndyGo app or at indygo.net, or call 317-635-3344.</p>"
 + FIG +
 "<h2>Taxis and rideshares</h2><p>Taxis and app rides use the ground transportation area at the terminal; follow the signs after baggage claim. The drive downtown takes about 20 minutes outside rush hour.</p>"
 "<h2>Best option by area</h2>"
 + tbl(['Where you are staying', 'Approx. distance', 'Best option'], [
  ['Downtown / Convention Center / Lucas Oil Stadium', 'about 15 miles', 'Taxi, rideshare or private car'],
  ['Mass Ave and Fountain Square', 'about 16 miles', 'Taxi or rideshare'],
  ['Speedway (Indianapolis Motor Speedway)', 'about 8 miles', 'Private car booked ahead in race weeks'],
  ['Carmel / Fishers', 'about 25–30 miles', 'Private car with a fixed price'],
  ['Bloomington (Indiana University)', 'about 45 miles', 'Private car with a fixed price']]) +
 "<h2>Busy weeks</h2><p>During the Indianapolis 500 in May, Gen Con, big conventions and Colts home games, rideshare lines and prices jump. A car booked ahead skips both.</p>"
 + LATE +
 "<h2>Going back to the airport</h2><p>Airlines advise about 2 hours before a domestic flight. From downtown allow 20–30 minutes on the road, more in race weeks.</p>"
 "<p>Book on our <a href='/indianapolis-airport-transportation/'>Indianapolis Airport Transportation</a> page; prices are per vehicle with free cancellation up to 24 hours before pickup.</p>"
 + faq('Indianapolis Airport transportation', [
  ('Is there a bus from Indianapolis Airport to downtown?', 'Yes, IndyGo Route 8 (Washington) runs from the airport to downtown; an all-day IndyGo pass costs $6.'),
  ('How far is Indianapolis Airport from downtown?', 'About 15 miles, usually around 20 minutes by car.'),
  ('How do I get from IND to the Indianapolis Motor Speedway?', 'By taxi, rideshare or a private car booked ahead; in race weeks booking ahead avoids long lines.'),
  ('Can I book a car from IND to Bloomington?', 'Yes, ask for Bloomington on our Indianapolis Airport Transportation page.'),
  ('Can I book a ride back to IND?', 'Yes, book a round trip or a separate airport ride on the same page.')]) +
 src([('Indianapolis International Airport: IndyGo scheduled bus service', 'https://www.ind.com/transportation-car-rental/scheduled-bus-service'), ('Indianapolis International Airport: 10th anniversary of the Weir Cook Terminal', 'https://www.ind.com/about/media/media-releases/indy-airport-celebrates-10th-anniversary-of-new-terminal')])
 )))

X = {}
X[1535] = (
 "<h2>When to go</h2><p>The Dominican Republic's dry, busy season runs from about December to April, when prices peak around Christmas, New Year and Easter. June to November is hurricane season, with the highest risk usually from August to October; storms are not constant, but travel insurance and flexible plans make sense. School-holiday weeks fill family resorts first, so book rooms and transfers early for those dates.</p>"
 "<h2>What to pack for kids</h2><ul>"
 "<li>Swimwear for every day, rash guards and reef-safe sunscreen: the kids will be in the water from morning to evening.</li>"
 "<li>Water shoes for the slides, the beach and any excursion.</li>"
 "<li>A light layer for air-conditioned restaurants and the transfer van.</li>"
 "<li>Snacks and a tablet or book for the 45-minute ride from the airport, plus any medicine you need in your hand luggage.</li></ul>"
 "<h2>Day trips from Uvero Alto</h2><p>Most families stay put, but a few outings are easy from the resort: <strong>Macao Beach</strong> for wild surf and a local lunch, the shops and restaurants of <strong>Bávaro</strong>, or a boat day to <strong>Saona Island</strong>, which leaves from Bayahibe on the south coast. Many tour companies pick up at the resort; for a private car to Bayahibe, see our <a href='/punta-cana-airport-to-bayahibe/'>Bayahibe transfer</a> (from USD 100).</p>")
X[1390] = (
 "<h2>About Punta Cana International Airport</h2><p>PUJ opened in the 1980s, built and run by the Grupo Puntacana, and is often described as the world's first privately owned international airport. Its terminals are known for their open-air design and palm-thatched roofs, so you feel the warm air as soon as you step off the plane. Arrivals are spread across Terminal A and Terminal B; your boarding pass or the airline's site tells you which one you use.</p>"
 "<h2>No nonstop from your city?</h2><p>Many travelers connect through a big hub with daily service to Punta Cana. From the United States, common connections run through Miami, Charlotte, Atlanta, Newark and New York JFK; from Europe, through Madrid or Paris; from Latin America, through Panama City or Bogotá. Leave enough time for the connection, because a missed onward flight often means the next day in high season.</p>"
 "<h2>Best time to book</h2><p>Winter (December to April) is the busiest and most expensive season, with the most nonstop flights. Summer has fewer seasonal routes but lower prices, and hurricane season runs June to November. Booking flights early for Christmas, New Year, Easter and US school holidays makes the biggest difference.</p>"
 "<h2>What it costs for a family of four</h2><p>Once you land, a private minivan for four to Bávaro, Cap Cana or Punta Cana Village is from USD 40 one way. Taxis at the stand charge per car too, but they don't carry car seats and you negotiate at the curb after a long flight.</p>")
X[1538] = (
 "<h2>Staying at Hyatt Ziva Cap Cana</h2><p>Hyatt Ziva Cap Cana is an all-inclusive resort for all ages on Juanillo Beach, with Canapolis as its water park. Its sister resort next door, Hyatt Zilara Cap Cana, is adults only, so couples who want quiet and families who want slides can stay side by side. Both sit inside Cap Cana, about 15–20 minutes from the airport.</p>"
 "<h2>A day at Canapolis with kids</h2><ul>"
 "<li>Measure your children before the trip: under 1.20 m they use the splash areas and lazy river, not the big slides.</li>"
 "<li>Go early or late afternoon, when the sun is softer and lines are short.</li>"
 "<li>Bring rash guards, water shoes and reef-safe sunscreen; reapply after every few slides.</li>"
 "<li>Plan shade breaks and drinks: the Caribbean sun is strong even on cloudy days.</li></ul>"
 "<h2>From your gate to the resort, step by step</h2>" + steps([
  "Pass immigration with your e-ticket QR code and collect your bags.",
  "Walk out of the open-air terminal without stopping for offers inside.",
  "Your driver waits outside with your name sign at the meeting point in your confirmation.",
  "Car seats you asked for are already fitted; the ride to Cap Cana takes about 15–20 minutes."]) +
 "<h2>What it costs for a family of four</h2><p>A private minivan from the airport to Cap Cana is from USD 40 one way, or USD 80 for the round trip, with space for suitcases and a stroller. A sedan from USD 35 suits up to three passengers with normal luggage.</p>"
 + LATE +
 "<h2>Going back to the airport</h2><p>Cap Cana is the closest resort area to PUJ. Leave about 3 hours before an international flight, plus the short drive. Book the return with your arrival and the pickup time is set for you.</p>")
X[1542] = (
 "<h2>More to do in the park</h2><ul>"
 "<li><strong>Iguabonita Cave Expedition:</strong> a hike up the El Farallón cliff, about 100 m (328 ft) high, then down through a network of caves and tunnels.</li>"
 "<li><strong>Buggies</strong> on dirt tracks through the countryside.</li>"
 "<li><strong>Horseback riding</strong> on park trails.</li>"
 "<li><strong>Botanical gardens,</strong> including native orchids, on the walk to the cenote.</li></ul>"
 "<h2>Choosing a package</h2><p>Most visitors buy a package rather than single activities. Before you pay, check: which activities are included (cenote, zipline, cave, buggies), whether lunch and drinks are included, the pickup time from your hotel, the minimum age and weight for ziplines and buggies, and the cancellation rules. Prices differ a lot between sellers for the same day, so compare the official site with your hotel's tour desk.</p>"
 "<h2>From the airport to Cap Cana, step by step</h2>" + steps([
  "Pass immigration with your e-ticket QR code and collect your bags.",
  "Walk out of the open-air terminal; drivers wait outside with name signs.",
  "Ride about 15–20 minutes to your Cap Cana hotel and plan the park for another day.",
  "On park day, use the package pickup or a short taxi inside Cap Cana."]) +
 "<h2>What it costs for a family of four</h2><p>A private minivan from Punta Cana Airport to Cap Cana is from USD 40 one way for the family, from USD 35 for a sedan with up to three passengers. From Bávaro hotels, many park packages include the pickup, so compare that before booking a separate car.</p>"
 + LATE)
X[1560] = (
 "<h2>Sunrise and sunset times through the year</h2>"
 + tbl(['Month', 'Sunrise (approx.)', 'Sunset (approx.)'], [
  ['December–January', 'about 6:50–7:00', 'about 6:00–6:15 pm'],
  ['March–April', 'about 6:15–6:40', 'about 6:30–6:45 pm'],
  ['June–July', 'about 6:00–6:10', 'about 7:00–7:10 pm'],
  ['September–October', 'about 6:15–6:30', 'about 6:15–6:40 pm']]) +
 "<p>The Dominican Republic stays on Atlantic Standard Time (UTC−4) all year, with no daylight saving time, so times shift only with the seasons. Check a sunrise app for your exact date.</p>"
 "<h2>Photo tips</h2><ul>"
 "<li>Arrive 20–30 minutes before sunrise: the sky colors are often best before the sun appears.</li>"
 "<li>Use palms, fishing boats or a pier to frame the horizon.</li>"
 "<li>Shoot into the light, then turn around: the soft light on the beach and hotels behind you is just as good.</li>"
 "<li>After sunset, the blue hour lasts about 20 minutes and is ideal for photos of lit terraces and pools.</li></ul>"
 "<h2>Weather and season</h2><p>December to April is the driest stretch, with the clearest mornings. From June to November, short tropical showers are common and hurricane season runs its course, but showers often pass quickly and can make for dramatic skies.</p>"
 "<h2>Sunset by boat</h2><p>Catamaran and party-boat tours along the Bávaro coast often time their return for late afternoon. Day trips to Saona Island leave from Bayahibe, on the southern coast, and come back in the afternoon. Ask the operator whether your trip is on the water at sunset before you book.</p>")
X[1653] = (
 "<h2>A terminal for every airline</h2><p>In the 1950s and 1960s, Idlewild was planned as \"Terminal City\": instead of one big building, major airlines built their own terminals around a central area. Two became famous. Pan Am's Worldport, opened in 1960 with its flying-saucer roof, was demolished in the 2010s. Eero Saarinen's swooping <strong>TWA Flight Center</strong>, opened in 1962, survived and reopened in 2019 as the <strong>TWA Hotel</strong>, where you can still visit the restored terminal lobby.</p>"
 "<h2>Supersonic years</h2><p>British Airways and Air France flew the Concorde to JFK from 1977 until the aircraft retired in 2003, crossing from London or Paris in about three and a half hours. A British Airways Concorde is now on display at the Intrepid Museum in Manhattan.</p>"
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags and walk out to the arrivals hall of your terminal.",
  "<strong>AirTrain:</strong> follow the AirTrain signs; it is free between terminals and you pay when you exit at Jamaica or Howard Beach.",
  "<strong>Taxi:</strong> use only the official taxi line with a dispatcher; ignore people offering rides inside the terminal.",
  "<strong>Private car:</strong> your driver meets you at the place given in your confirmation and tracks your flight."]) +
 "<h2>What it costs for a family of four</h2><p>AirTrain plus subway is about USD 11.75 a person, so about USD 47 for four, with stairs and transfers. A yellow cab is a USD 70 flat fare to Manhattan plus taxes, fees, peak and congestion surcharges, tolls and tip, about USD 95–110 in total. Our private SUV to Manhattan is USD 145 for the car, fixed in advance and with room for luggage.</p>"
 + LATE)
X[1637] = (
 "<h2>Wine country and the coast from the airport</h2><p>Bordeaux-Mérignac sits west of the city, which makes it a good starting point for the vineyards and the Atlantic. The <strong>Médoc</strong> and Margaux châteaux lie to the north-west, along the Gironde estuary. <strong>Saint-Émilion</strong>, a UNESCO World Heritage site since 1999, is east of the city on the right bank of the Dordogne. To the south-west, <strong>Arcachon Bay</strong>, Cap Ferret and the <strong>Dune du Pilat</strong>, Europe's tallest sand dune, are about an hour's drive. With luggage, a car straight from the airport avoids changing trains in the city.</p>")
X[1249] = (
 "<h2>About Indianapolis International Airport</h2><p>IND moved into the <strong>Colonel H. Weir Cook Terminal</strong> in November 2008, a USD 1.1 billion midfield terminal named after a World War I flying ace from Indiana. It was the first LEED-certified airport terminal in the United States and is regularly named the best airport of its size in North America. Everything sits in one terminal with two concourses, so the walk from your gate to baggage claim and ground transportation is short.</p>"
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Walk from Concourse A or B to the central Civic Plaza and baggage claim on the lower level.",
  "<strong>IndyGo:</strong> follow the ground transportation signs to the bus stop.",
  "<strong>Taxi or rideshare:</strong> follow the signs to the marked pickup areas.",
  "<strong>Private car:</strong> your driver meets you at the place given in your confirmation and tracks your flight."]) +
 "<h2>What it costs for a family of four</h2><p>Four all-day IndyGo passes at $6 come to $24, with stops along Washington Street and a walk from the bus to your hotel. A taxi or rideshare charges one fare for the car, which usually makes it cheaper per person than the bus for four people with luggage. A private car adds a fixed price agreed before you fly, car seats on request and a driver who waits if you land late.</p>")
for p in P:
    if p['id'] in X:
        i = p['content'].index('<h2>FAQ:')
        p['content'] = p['content'][:i] + X[p['id']] + p['content'][i:]
# JFK table update
for p in P:
    if p['id'] == 1653:
        p['content'] = p['content'].replace("['AirTrain + subway or LIRR', 'AirTrain fare + subway or train fare'", "['AirTrain + subway or LIRR', 'USD 8.75 AirTrain + USD 3 subway (or LIRR)'")

for p in P:
    assert len(p['title']) <= 60, (p['id'], len(p['title']))
    assert 120 <= len(p['excerpt']) <= 175, (p['id'], len(p['excerpt']))
    json.dump(p, open(os.path.join(D, '%d.json' % p['id']), 'w'), ensure_ascii=False)
json.dump([p['id'] for p in P], open(os.path.join(D, 'index.json'), 'w'))
print([(p['id'], len(p['title']), len(p['excerpt']), len(p['content'].replace('<', ' <').split())) for p in P])
