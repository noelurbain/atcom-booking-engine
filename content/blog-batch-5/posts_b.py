"""Batch 5, part B: Riviera Maya guides (theme parks, sargassum, magical towns, solo travel, shuttles)."""
from common import *
P = []
CUN = lnk('cancun-airport-transportation', 'Cancun Airport Transportation')

# ---------- Theme parks (1641) ----------
c = p('<strong>Quick answer:</strong> the big theme parks of the Riviera Maya sit along the coast between Cancún and Tulum. Xcaret, Xplor and Xenses are just south of Playa del Carmen, about an hour from Cancún Airport; Xel-Há is further south near Tulum; Xoximilco and Ventura Park are in Cancún itself. Most parks sell packages with a hotel pickup, but if you are going straight from the airport or travelling as a family, a private car lets you set your own times. Our private minivan from Cancún Airport to the Playa del Carmen area is <strong>USD 85</strong>.')
c += upd('Cancun Airport Transportation')
c += h2('The parks at a glance') + tbl(['Park', 'What it is', 'Where', 'From Cancún Airport (private minivan)'], [
    ['Xcaret', 'Nature park with underground rivers, beach, wildlife and the evening show', 'South of Playa del Carmen', 'Playa del Carmen area, USD 85'],
    ['Xplor and Xplor Fuego', 'Zip lines, amphibious vehicles, underground rivers (Fuego at night)', 'Next to Xcaret', 'Playa del Carmen area, USD 85'],
    ['Xenses', 'Sensory park with optical illusions and a mud river', 'Next to Xcaret', 'Playa del Carmen area, USD 85'],
    ['Xel-Há', 'Natural aquarium inlet for snorkelling, all-inclusive', 'Between Akumal and Tulum', 'Akumal area, USD 105'],
    ['Xoximilco', 'Evening Mexican fiesta on decorated boats', 'Cancún, south of the Hotel Zone', 'Cancún area, USD 44'],
    ['Ventura Park', 'Water park, rides and dolphin area', 'Cancún Hotel Zone', 'Hotel Zone, USD 44'],
    ['Selvática', 'Zip lines and cenote swims in the jungle', 'Ruta de los Cenotes, Puerto Morelos', 'Puerto Morelos area, USD 60']])
c += p('Our prices are per vehicle, one way, for up to the whole family. Park tickets are sold by the parks themselves; check current prices and opening hours on their official websites before you go, as they change by season and promotion.') + FIG
c += h2('Getting there: park transport or private car?') + p('Grupo Xcaret and most other parks offer transport from major hotel zones for an extra charge, on fixed pickup schedules shared with other guests. That suits a couple staying in the Hotel Zone. A private car makes more sense when you are going to a park on your arrival or departure day with luggage, staying in a villa or a smaller hotel outside the pickup routes, travelling with small children who need car seats, or want to leave when the kids are tired rather than when the bus does.')
c += h2('Planning tips') + ul([
    '<strong>One park a day:</strong> Xcaret alone fills a day, especially if you stay for the evening show.',
    '<strong>Arrive early:</strong> the parks open in the morning and the first hours are the least crowded.',
    '<strong>Biodegradable sunscreen only:</strong> parks with rivers and cenotes ask for mineral, reef-safe sunscreen.',
    '<strong>Bring dry clothes:</strong> you will get wet at almost every park.',
    '<strong>Mind the drive back:</strong> leaving Xcaret after the show means a late drive to Cancún; book your pickup time in advance.'])
c += h2('Which park for whom?') + ul([
    '<strong>Families with young children:</strong> Xel-Há (calm water, all-inclusive food) or Ventura Park.',
    '<strong>Teens and adventure lovers:</strong> Xplor or Selvática.',
    '<strong>Culture and a big show:</strong> Xcaret.',
    '<strong>A night out with friends:</strong> Xoximilco.'])
c += h2('From the airport to a park on arrival day') + p('Some travelers land early and go straight to a park before checking in. Ask for a larger vehicle to fit your suitcases, or have the driver drop the bags at your hotel first. Most parks have lockers, but not for big suitcases.')
c += p('See prices and book on our ' + CUN + ' page.' + PER)
c += faq('Riviera Maya theme parks', [
    ('How far is Xcaret from Cancún Airport?', 'About an hour by road; it is just south of Playa del Carmen.'),
    ('Which theme parks are in Cancún itself?', 'Xoximilco and Ventura Park. The larger parks are along the coast to the south.'),
    ('How much is a private transfer from Cancún Airport to Xcaret?', 'USD 85 per minivan to the Playa del Carmen area with Airport Transportation (December 2026).'),
    ('Is Xel-Há good for children?', 'Yes, its calm inlet and all-inclusive format make it a popular choice for families.'),
    ('Can I use regular sunscreen at the parks?', 'Parks with rivers and cenotes ask visitors to use biodegradable, reef-safe sunscreen.')])
c += src([('Grupo Xcaret: parks and tours (official)', 'https://www.xcaret.com/en/cancun-theme-parks/')])
P.append(dict(id=1641, old_att=6897, title='Riviera Maya Theme Parks: Which One, and How to Get There',
    excerpt='Xcaret, Xplor, Xenses, Xel-Há, Xoximilco, Ventura Park and Selvática: where each park is, who it suits, and private transfers from Cancún Airport from USD 44.',
    image=img('riviera-maya-theme-parks-guide', 'Jungle river and cenote at a Riviera Maya park',
        'Photorealistic wide photo of a clear turquoise jungle river flowing into a cave opening surrounded by tropical plants and limestone rocks, sunlight through the trees, no people, no text, no logos.'),
    inline=img('riviera-maya-park-transfer', 'Riviera Maya park'), content=c))

# ---------- Sargassum (1638) ----------
c = p('<strong>Quick answer:</strong> sargassum is a floating brown seaweed that washes up on Caribbean beaches, mostly between spring and early autumn. 2026 was a record year in Quintana Roo: arrivals peaked in June and July and dropped from August, and November and December are usually the months with the least. Cancún\'s Hotel Zone beaches facing the open Caribbean get more of it than the calm bay beaches facing Isla Mujeres. The state\'s monitoring network publishes a color-coded map of every beach.')
c += upd()
c += h2('What sargassum is') + p('Sargassum is a free-floating seaweed that grows in the Atlantic and drifts into the Caribbean with the currents. Out at sea it is harmless and shelters fish and turtles. On the beach it piles up, turns brown and smells of sulphur as it decays, which is why hotels and the authorities collect it every morning during the season.') + FIG
c += h2('When it arrives') + p('The season usually starts in spring and runs to early autumn. In 2026 it began unusually early and turned into one of the worst years on record: about 110,000 tonnes had been collected in Quintana Roo by mid-August, against 94,000 in all of 2025, with the peak in June and July. Arrivals fell from August and were expected to be minimal in November and December, with the next season possibly starting as early as January 2027.')
c += h2('Which beaches are affected') + ul([
    '<strong>Usually less affected:</strong> the calm beaches on the Bahía de Mujeres side of Cancún (Playa Langosta, Playa Tortugas, Playa Caracol), Isla Mujeres\' north shore and Costa Mujeres face away from the open sea and tend to get less.',
    '<strong>Usually more affected:</strong> beaches facing the open Caribbean, such as the long stretch of the Cancún Hotel Zone from km 9 southwards, Puerto Morelos, Tulum and Mahahual. In 2026 Tulum and Mahahual were among the hardest hit.',
    '<strong>Cozumel\'s west coast</strong> faces the mainland and is often clearer than the east coast.'])
c += p('Conditions change week to week with the wind, so check before you plan a beach day.')
c += h2('How to check before you go') + ul([
    '<strong>The monitoring map:</strong> the Quintana Roo Sargassum Monitoring Network rates each beach as red, orange, yellow, green or free of algae; the map is at sargazo.info.',
    '<strong>Ask your hotel:</strong> resorts know their own beach and often clean it at dawn.',
    '<strong>Have a plan B:</strong> cenotes, Isla Mujeres or a theme park are good days out when the beach is covered.'])
c += h2('Is it harmful?') + p('Fresh sargassum in the water is not dangerous. Decaying piles on the beach release hydrogen sulphide, which smells bad and can bother people with asthma, so avoid lying next to large piles. Swimming among thick mats is unpleasant rather than risky.')
c += h2('Planning around sargassum') + p('If beaches matter most, travel between November and March. If you go in summer, consider a hotel on the bay side of Cancún, Isla Mujeres or Costa Mujeres. Our private transfers from Cancún Airport go to all of these areas: the Hotel Zone from USD 44, Costa Mujeres from USD 74 and the Isla Mujeres ferry from USD 54 per minivan.')
c += p('See prices and book on our ' + CUN + ' page.' + PER)
c += faq('sargassum in Cancún', [
    ('When is sargassum season in Cancún?', 'Usually from spring to early autumn; in 2026 it peaked in June and July.'),
    ('Which months have the least sargassum?', 'November and December are usually the best months.'),
    ('Which Cancún beaches have less sargassum?', 'The bay beaches facing Isla Mujeres, such as Playa Langosta and Playa Tortugas, usually get less than the open Caribbean side.'),
    ('Where can I check sargassum levels?', 'On the Quintana Roo monitoring network\'s color-coded map at sargazo.info.'),
    ('Is sargassum dangerous?', 'Not in the water. Rotting piles on the beach smell and can bother people with asthma.')])
c += src([('Mexico News Daily: sargassum levels begin to drop after record peak (Aug 2026)', 'https://mexiconewsdaily.com/news/sargassum-seaweed-mexico-drop/'),
          ('Por Esto: record sargassum collected in Quintana Roo in 2026', 'https://www.poresto.com/quintana-roo/2026/10/1/sargazo-en-quintana-roo-2026-rompe-record-con-138-mil-toneladas-recolectadas.html')])
P.append(dict(id=1638, old_att=6889, title='Sargassum in Cancún: When, Where, and How to Plan Around It',
    excerpt='When sargassum reaches Cancún, which beaches get the least, how to check the monitoring map, and where to stay if beaches matter most (updated Dec 2026).',
    image=img('sargassum-cancun-beach-guide', 'Clean Caribbean beach in Cancún',
        'Photorealistic wide photo of a clean white-sand Caribbean beach with turquoise water and a thin line of brown seaweed far along the shore, palm trees, morning light, no people, no text, no logos.'),
    inline=img('sargassum-seaweed-cancun', 'Sargassum seaweed on a Cancún beach'), content=c))

# ---------- Magical towns (1656) ----------
c = p('<strong>Quick answer:</strong> four of Quintana Roo\'s towns carry Mexico\'s official "Pueblo Mágico" title: <strong>Isla Mujeres, Tulum, Bacalar and Cozumel</strong>. Just across the state line in Yucatán, <strong>Valladolid</strong> and <strong>Izamal</strong> are two of the best-loved. All can be reached from Cancún Airport, from 30 minutes (Isla Mujeres, by ferry) to about 4 hours (Bacalar).')
c += upd('Cancun Airport Transportation')
c += h2('The towns at a glance') + tbl(['Town', 'Known for', 'From Cancún Airport', 'Private minivan (one way)'], [
    ['Isla Mujeres', 'Small island, golf carts, Playa Norte', 'Ride to the ferry + crossing', 'To the ferry, USD 54'],
    ['Cozumel', 'Diving, reefs, quiet west coast', 'Ride to Playa del Carmen + ferry', 'To the ferry, USD 89'],
    ['Tulum', 'Clifftop ruins, beach hotels, cenotes', 'About 2 hours', 'Tulum town USD 160'],
    ['Bacalar', 'Lagoon of seven colors', 'About 4 hours', 'USD 555'],
    ['Valladolid (Yucatán)', 'Colonial centre, cenotes, near Chichén Itzá', 'About 2 hours', 'USD 305'],
    ['Izamal (Yucatán)', 'The yellow town and its convent', 'About 3.5 hours', 'Ask us for a quote']])
c += FIG
c += h2('Isla Mujeres') + p('A short ferry ride from Cancún, Isla Mujeres is small enough to explore by golf cart in a day. Playa Norte has calm, shallow water, and the south tip at Punta Sur has sea views and a small sculpture park. The ferry leaves from Puerto Juárez and the Hotel Zone; see our guide on getting from Cancún Airport to Isla Mujeres.')
c += h2('Cozumel') + p('Mexico\'s largest Caribbean island is famous for its reefs and for its quiet west coast. The passenger ferry leaves from Playa del Carmen, about an hour from Cancún Airport by road. Our minivan to the ferry is USD 89.')
c += h2('Tulum') + p('Tulum combines the clifftop Mayan site, a long beach of boutique hotels and dozens of cenotes inland. Tulum now has its own airport, but from Cancún the drive is about 2 hours; our minivan to Tulum town is USD 160 and to the Tulum hotel zone USD 180.')
c += h2('Bacalar') + p('Bacalar sits on a long freshwater lagoon whose bands of blue and turquoise give it the name "lagoon of seven colors". It is about 4 hours from Cancún; Tulum and Chetumal airports are closer. Our minivan from Cancún Airport is USD 555.')
c += h2('Valladolid and Izamal') + p('Valladolid, in Yucatán, has a colonial centre, the cenote Zací in the middle of town and Chichén Itzá about 45 minutes away, which makes it a good base. Izamal, further west, is known as the yellow town for its painted buildings and its huge Franciscan convent. Our minivan from Cancún Airport to Valladolid is USD 305; for Izamal, ask us for a quote.')
c += h2('Tips for visiting the Pueblos Mágicos') + ul([
    '<strong>Stay a night:</strong> the towns are at their best early in the morning and in the evening, after the day trips leave.',
    '<strong>Carry cash in pesos:</strong> small shops and cenotes often do not take cards.',
    '<strong>Combine stops:</strong> Valladolid and Chichén Itzá, or Tulum and Cobá, fit in one trip.',
    '<strong>Book the ride:</strong> a private driver can stop at a cenote on the way.'])
c += p('See prices and book on our ' + CUN + ' page.' + PER)
c += faq('magical towns near Cancún', [
    ('Which Pueblos Mágicos are in Quintana Roo?', 'Isla Mujeres, Tulum, Bacalar and Cozumel.'),
    ('Which magical town is closest to Cancún?', 'Isla Mujeres, a short ferry ride from Cancún.'),
    ('How far is Valladolid from Cancún Airport?', 'About 2 hours by road; our private minivan is USD 305.'),
    ('Can I visit Chichén Itzá from Valladolid?', 'Yes, it is about 45 minutes away, which makes Valladolid a popular base.'),
    ('How far is Bacalar from Cancún?', 'About 4 hours by road.')])
c += src([('Ruptura 360: Bacalar, Cozumel, Isla Mujeres and Tulum recognised as Pueblos Mágicos', 'https://ruptura360.mx/el-estado/pueblos-magicos-de-quintana-roo-rehiletes/')])
P.append(dict(id=1656, old_att=7033, title='Magical Towns Near Cancún: Isla Mujeres to Valladolid',
    excerpt='Isla Mujeres, Cozumel, Tulum, Bacalar, Valladolid and Izamal: what each Pueblo Mágico is known for, how far it is from Cancún, and private transfer prices.',
    image=img('magical-towns-near-cancun', 'Colorful colonial street in a Yucatán town',
        'Photorealistic wide photo of a colonial street in a small Mexican town with brightly painted yellow and pastel facades, a church tower, a few parked cars, warm afternoon light, no text, no logos, no visible faces.'),
    inline=img('pueblos-magicos-cancun-day-trips', 'A magical town near Cancún'), content=c))

# ---------- Solo travel (1660) ----------
c = p('<strong>Quick answer:</strong> Cancún is one of the easiest places in Mexico to travel alone: the airport is well organised, the Hotel Zone and Playa del Carmen are busy and walkable, and buses link the coast. The main things to know are how to get out of the airport without being pulled into sales pitches, which rides are safe at night, and how to plan day trips on your own. A private minivan from the airport to the Hotel Zone costs <strong>USD 44</strong>, and the ADO bus is the budget choice.')
c += upd('Cancun Airport Transportation')
c += h2('Leaving the airport on your own') + p('After customs at Cancún Airport you walk through a hall of desks offering taxis, tours and "free" transport; most are selling timeshare presentations. Keep walking, say "no, gracias" and go outside. Your options:') + tbl(['Option', 'Price', 'Best for'], [
    ['ADO bus', 'Lowest', 'Downtown Cancún and Playa del Carmen, light bags, daytime'],
    ['Airport taxi', 'Fixed at the desk; agree before you get in', 'Walk-up rides'],
    ['Shared shuttle', 'Per person', 'Daytime arrivals on a budget, with several hotel stops'],
    ['Private transfer', 'From USD 44 per minivan (Hotel Zone)', 'Late arrivals, door to door, no waiting']])
c += FIG
c += h2('Arriving at night') + p('If your flight lands late, book your ride before you fly. A pre-booked driver tracks the flight and waits at the meeting point, so you are not choosing a ride in the dark with your bags. Share the booking details with someone at home.')
c += h2('Where to stay as a solo traveler') + ul([
    '<strong>Cancún Hotel Zone:</strong> resorts, beaches and nightlife along one road, with buses running all day.',
    '<strong>Downtown Cancún:</strong> cheaper hotels and hostels, local food, the ADO station and buses to the beaches.',
    '<strong>Playa del Carmen:</strong> walkable Fifth Avenue, ferries to Cozumel, easy to meet people.',
    '<strong>Isla Mujeres or Tulum:</strong> slower and smaller, good for a few quiet days.'])
c += h2('Getting around alone') + p('The R-1 and R-2 buses run along the Hotel Zone and into downtown day and night. ADO buses link Cancún, Playa del Carmen, Tulum and Valladolid. Taxis do not use meters, so agree the fare before you get in. Ride apps operate in parts of the area but pickups can be restricted, especially at the airport.')
c += h2('Staying safe') + ul([
    'Check your government\'s travel advice for Quintana Roo before you go; the US State Department and others update theirs regularly.',
    'Use ATMs inside banks or malls and carry only what you need for the day.',
    'Watch your drink in bars and clubs and keep an eye on your phone in crowded areas.',
    'Swim at beaches with lifeguards and check the flag colors; currents on the open-sea side of the Hotel Zone can be strong.',
    'Tell your hotel or a friend where you are going on day trips.'])
c += h2('Day trips you can do alone') + p('Isla Mujeres by ferry, Playa del Carmen and Cozumel, Tulum and its ruins, the cenotes along the Ruta de los Cenotes, and Chichén Itzá with a night in Valladolid all work well solo, by bus or with a driver for a day.')
c += p('See prices and book on our ' + CUN + ' page.' + PER)
c += faq('traveling alone to Cancún', [
    ('Is Cancún good for solo travelers?', 'Yes. The Hotel Zone and Playa del Carmen are busy, walkable and well connected by bus.'),
    ('How do I get from Cancún Airport to my hotel alone?', 'By ADO bus to downtown or Playa del Carmen, by airport taxi, or by a private transfer from USD 44 to the Hotel Zone.'),
    ('What are the people in the airport arrivals hall selling?', 'Mostly timeshare presentations and tours. Walk past and go outside to your ride.'),
    ('Do taxis in Cancún use meters?', 'No. Agree the fare before you get in.'),
    ('What is the best solo day trip from Cancún?', 'Isla Mujeres by ferry is easy and close; Chichén Itzá with a night in Valladolid is a good longer trip.')])
c += src([('U.S. Department of State: Mexico travel advisory', 'https://travel.state.gov/en/international-travel/travel-advisories/mexico.html')])
P.append(dict(id=1660, old_att=7062, title='Traveling Alone to Cancún: Airport, Rides and Safety Tips',
    excerpt='Solo trip to Cancún: getting out of the airport without the sales pitch, ADO buses, private transfers from USD 44, where to stay and how to stay safe.',
    image=img('traveling-alone-to-cancun', 'Solo traveler on a Cancún beach path',
        'Photorealistic wide photo of a single backpack and sun hat resting on a wooden bench by a quiet Caribbean beach path at sunrise, turquoise sea and palm trees, no people, no text, no logos.'),
    inline=img('cancun-solo-travel-airport', 'Solo travel in Cancún'), content=c))

# ---------- Shuttle tips (1670) ----------
c = p('<strong>Quick answer:</strong> the right airport ride depends on how many you are, when you land and how much luggage you carry. A <strong>shared shuttle</strong> charges per person and stops at several hotels; a <strong>private transfer</strong> charges per vehicle and goes straight to your door. For two or more people, or for any late arrival, a private car is often the same price or cheaper than shared seats. Check five things before you book: what the price covers, how the driver finds you, what happens if your flight is late, the vehicle size and the cancellation terms.')
c += upd()
c += h2('Shared shuttle or private transfer?') + tbl(['', 'Shared shuttle', 'Private transfer'], [
    ['Price', 'Per person', 'Per vehicle, for the whole group'],
    ['Route', 'Several hotel stops', 'Straight to your address'],
    ['Waiting', 'Until the van fills or the next departure', 'Driver waits for you'],
    ['Late flights', 'May not wait; check the rules', 'Driver tracks your flight'],
    ['Child seats', 'Rarely', 'Can be added when you book'],
    ['Best for', 'Solo travelers on a budget, daytime', 'Families, groups, late arrivals, villas']])
c += p('A quick way to compare: multiply the shuttle price by the number of people in your group and compare it with a private vehicle. At Cancún, for example, our private minivan to the Hotel Zone is USD 44 for the whole group, one way.') + FIG
c += h2('Five things to check before you book') + ol([
    '<strong>What the price covers:</strong> is it per person or per vehicle, one way or return, with taxes and airport fees included?',
    '<strong>How the driver finds you:</strong> a clear meeting point in your confirmation, a name sign and a phone or WhatsApp number that works.',
    '<strong>Flight delays:</strong> does the company track your flight, and how long is the free waiting time after you land?',
    '<strong>Vehicle size:</strong> enough seats and luggage space for everyone; golf bags, surfboards and strollers need saying in advance.',
    '<strong>Cancellation and changes:</strong> can you cancel or change the time for free, and up to when?'])
c += h2('Signs of a reliable company') + ul([
    'A fixed price shown before you pay, with no extra charges at the curb.',
    'Licensed vehicles and drivers, with insurance for passenger transport.',
    'Recent reviews from travelers on the same route.',
    'A confirmation by email with the booking number, the meeting point and a contact number.',
    'Customer service you can reach before and during the trip.'])
c += h2('Avoiding airport touts') + p('At many tourist airports, people in the arrivals hall offer rides, often as part of a sales pitch. If you have booked, walk past them and go to the meeting point in your confirmation. If you have not, use the official taxi desk or rank and agree the price before you get in.')
c += h2('Booking the return trip') + p('Book the ride back to the airport at the same time. Give your flight time and hotel address, and allow enough time for check-in: at least 2 hours for domestic and 3 hours for international flights, plus the drive.')
c += p('Search your airport on our ' + lnk('destinations', 'destinations') + ' page to see private transfer prices.' + PER)
c += faq('choosing an airport shuttle', [
    ('Is a shared shuttle cheaper than a private transfer?', 'For one person, usually. For two or more, a private vehicle priced per car is often the same or cheaper.'),
    ('What happens if my flight is late?', 'With a private transfer that tracks your flight, the driver adjusts to your new arrival time. Check the rules for shared shuttles.'),
    ('Can I get a child seat on an airport shuttle?', 'Shared shuttles rarely have them. Add child or booster seats to a private transfer when you book.'),
    ('How do I find my driver at the airport?', 'Go to the meeting point in your confirmation; the driver holds a sign with your name.'),
    ('When should I book my airport transfer?', 'Before you fly, ideally when you book your hotel, and the return trip at the same time.')])
P.append(dict(id=1670, old_att=7217, title='Shared Shuttle or Private Transfer? 5 Checks Before You Book',
    excerpt='Shared shuttle or private airport transfer: how prices compare per person and per vehicle, what to check before booking, and how to spot a reliable company.',
    image=img('airport-shuttle-vs-private-transfer', 'Private van waiting at an airport curb',
        'Photorealistic wide photo of a clean dark minivan with the sliding door open at a modern airport arrivals curb, suitcases beside it, daylight, no text, no logos, no visible faces.'),
    inline=img('choosing-airport-shuttle-service', 'Choosing an airport shuttle'), content=c))
