"""Batch 5, part A: Isla Mujeres, Bacalar, Cali, Porto Alegre, Brasília."""
from common import *
P = []

# ---------- Isla Mujeres (1377) ----------
c = p('<strong>Quick answer:</strong> Isla Mujeres has no commercial airport, so you fly into Cancún (CUN) and take a ferry. The usual route is a ride from the airport to the Ultramar terminal at <strong>Puerto Juárez</strong> (about 30–40 minutes by road), then the ferry to the island. The regular Ultramar fare is <strong>MXN 399 one way or MXN 798 return</strong> per adult (prices from 26 November 2026). With Airport Transportation a private minivan from the airport to the ferry costs <strong>USD 54</strong> for the whole group.')
c += upd('Cancun Airport Transportation')
c += h2('Cancún Airport to Isla Mujeres at a glance') + tbl(['Step', 'Price', 'Time', 'Notes'], [
    ['Private transfer to the ferry', 'From USD 54 per minivan', 'About 30–40 min', 'Driver meets you at arrivals; door to pier'],
    ['Taxi or app car to the ferry', 'Varies; agree before you leave', 'About 30–40 min', 'Airport taxis are priced at the desk'],
    ['ADO bus + local transport', 'Cheapest, several changes', '1.5 hours or more', 'Bus to downtown, then taxi or bus to the pier'],
    ['Ultramar ferry', 'MXN 399 one way / 798 return (adult)', 'Short crossing', 'From Puerto Juárez, Playa Tortugas or Playa Caracol']])
c += h2('Step 1: from the airport to the ferry') + p('Cancún Airport is south of the city; Puerto Juárez is north of downtown, on the mainland facing the island. A pre-booked car is the simplest way with suitcases: the driver waits at arrivals, loads the bags and drops you at the terminal door. Our private minivan to the Isla Mujeres ferry is USD 54 one way; a Premium SUV or a minibus for a bigger group is USD 134.') + FIG
c += p('A taxi works too, but airport taxis are priced at the desk inside the terminal and cost more than the same ride across town; agree the fare before you get in. The ADO bus leaves from the terminals to downtown Cancún and is the cheapest option, but you then need a taxi or a city bus (the R-1 route runs towards Puerto Juárez) to the pier, which is a lot of handling with luggage.')
c += h2('Step 2: the ferry') + p('Ultramar runs the passenger ferries to Isla Mujeres from three places in Cancún: <strong>Puerto Juárez</strong> (Av. López Portillo, north of downtown), and two piers in the Hotel Zone, <strong>Playa Tortugas</strong> (Blvd. Kukulcán km 6.5) and <strong>Playa Caracol</strong> (km 9.5), which adds a pier fee. All arrive at the APIQROO maritime terminal in the island\'s town centre. Ultramar asks passengers to be at the pier 30 minutes before departure. From 26 November 2026 the regular fares are MXN 399 one way and MXN 798 return for adults, MXN 320 / 640 for children; Quintana Roo residents pay less with ID. Check departure times on Ultramar\'s website or by WhatsApp (+52 998 460 3084).')
c += h2('From your gate to the island, step by step') + ol([
    'Clear immigration and customs at Cancún (Terminal 2, 3 or 4, depending on your airline).',
    'Walk past the sales desks in the arrivals hall without stopping; they sell timeshares and tours.',
    '<strong>Private transfer:</strong> meet your driver outside at the meeting point in your confirmation. <strong>Taxi:</strong> pay at the official desk first.',
    'At Puerto Juárez, buy your Ultramar ticket at the counter (or online) and board with your bags.',
    'On the island, golf carts and taxis wait outside the terminal for hotels in the north and the south of the island.'])
c += h2('Which pier should you use?') + tbl(['If you are…', 'Best pier', 'Why'], [
    ['Coming straight from the airport', 'Puerto Juárez', 'Closest to the airport road, the most departures'],
    ['Staying in the Cancún Hotel Zone first', 'Playa Tortugas or Playa Caracol', 'No need to cross town'],
    ['Bringing a car', 'Punta Sam (car ferry)', 'North of Puerto Juárez; the passenger ferries do not take cars']])
c += h2('What it costs for a family of four') + p('Two adult and two child return tickets on Ultramar come to MXN 2,876 at the regular fare. Add the ride to the pier: our minivan is USD 54 each way for the whole family, door to pier, with the driver waiting if your flight is late. On the island itself, many visitors rent a golf cart for a day.')
c += LATE
c += h2('Going back to the airport') + p('Take a ferry that leaves the island at least 3.5 hours before an international flight: allow for the crossing, the drive from Puerto Juárez and check-in. Book the ride from the pier ahead and give the driver your ferry time.')
c += p('See prices and book on our ' + lnk('cancun-airport-transportation', 'Cancun Airport Transportation') + ' page.' + PER)
c += faq('Cancún Airport to Isla Mujeres', [
    ('Does Isla Mujeres have an airport?', 'Not for airline flights. Travelers fly into Cancún (CUN) and take the ferry from Cancún.'),
    ('How much is the ferry to Isla Mujeres?', 'Ultramar\'s regular fare is MXN 399 one way and MXN 798 return for adults, from 26 November 2026.'),
    ('Where does the ferry to Isla Mujeres leave from?', 'Puerto Juárez, north of downtown Cancún, and Playa Tortugas and Playa Caracol in the Hotel Zone.'),
    ('How much is a private transfer from Cancún Airport to the Isla Mujeres ferry?', 'From USD 54 per minivan with Airport Transportation, one way (December 2026).'),
    ('Can I take my car to Isla Mujeres?', 'Only on the car ferry from Punta Sam; the Ultramar passenger ferries do not carry cars.')])
c += src([('Ultramar: Isla Mujeres schedules, fares and piers', 'https://ultramarsales.ultramarferry.com/en/ferry-isla-mujeres.php'),
          ('Por Esto: new Ultramar fares from 26 Nov 2026', 'https://www.poresto.com/quintana-roo/2026/11/26/cuanto-cuesta-viajar-ferry-quintana-roo-son-tarifas-ultramar-xcaret.html')])
P.append(dict(id=1377, old_att=4545, title='Cancún Airport to Isla Mujeres: Ferry, Prices, Transfers',
    excerpt='How to get from Cancún Airport (CUN) to Isla Mujeres: the ride to the Puerto Juárez ferry, Ultramar fares from MXN 399, and private transfers from USD 54.',
    image=img('cancun-airport-to-isla-mujeres-ferry', 'Ferry crossing to Isla Mujeres on turquoise water',
        'Photorealistic wide photo of a white passenger ferry crossing calm turquoise Caribbean water towards a low island with palm trees and colorful houses, bright morning light, no text, no logos, no visible faces.'),
    inline=img('isla-mujeres-ferry-terminal-cancun', 'Ferry to Isla Mujeres from Cancún'), content=c))

# ---------- Bacalar (1410) ----------
c = p('<strong>Quick answer:</strong> Bacalar has no airport of its own. The closest is <strong>Chetumal (CTM)</strong>, about 40 km away (around 40 minutes), but most visitors fly into <strong>Cancún (CUN)</strong>, about 346 km and roughly 4 hours by road, or the newer <strong>Tulum airport (TQO)</strong>, which cuts the drive. The ADO bus from Cancún takes about 5.5 hours from MXN 680. With Airport Transportation a private minivan to Bacalar costs <strong>USD 555</strong> from Cancún and a Standard SUV <strong>USD 438</strong> from Tulum airport, per vehicle.')
c += upd('Cancun and Tulum Airport Transportation')
c += h2('Airports for Bacalar at a glance') + tbl(['Airport', 'Distance to Bacalar', 'Time by road', 'Private transfer (one way)'], [
    ['Chetumal (CTM)', 'about 40 km', 'about 40 min', 'Taxi about MXN 300–400'],
    ['Tulum (TQO)', 'about 190 km', 'about 2.5 hours', 'From USD 438 (Standard SUV), minivan USD 457'],
    ['Cancún (CUN)', 'about 346 km', 'about 4 hours', 'Minivan USD 555']])
c += h2('Flying into Cancún') + p('Cancún has by far the most international flights, which is why most travelers start there even though it is the furthest of the three. The road south passes Playa del Carmen, Tulum and Felipe Carrillo Puerto. A private driver makes the 4-hour trip in one go and can stop for food or a supermarket on the way; our minivan for up to the whole family is USD 555, and a Premium SUV or minibus USD 990.') + FIG
c += p('By bus, ADO runs from the Cancún downtown bus station to Bacalar about every hour, taking 5 hours 20 minutes to 5 hours 45 minutes, from MXN 680 (about USD 35). From the airport you first need a bus or ride to downtown, so allow a full day of travel. The Tren Maya also has a Bacalar station; check its timetable before you plan around it.')
c += h2('Flying into Tulum') + p('Tulum International Airport (TQO) is south of Tulum on the road towards Felipe Carrillo Puerto, so it saves well over an hour compared with Cancún. Fewer airlines fly there, but if yours does it is the better choice for Bacalar. Our prices from Tulum airport: Standard SUV USD 438, minivan USD 457, minibus USD 475.')
c += h2('Flying into Chetumal') + p('Chetumal (CTM) is only about 40 km from Bacalar, around 40 minutes by taxi for roughly MXN 300–400 (USD 15–21). It has fewer flights, mostly domestic connections through Mexico City. There is no direct bus from the airport; travelers take a short taxi to the ADO station in Chetumal and a bus from there, about MXN 110.')
c += h2('From your gate to Bacalar, step by step') + ol([
    'Clear immigration and customs (international flights arrive at Cancún or Tulum; Chetumal is mostly domestic).',
    'Walk past the sales desks in the arrivals hall; they sell timeshares and tours.',
    '<strong>Private transfer:</strong> meet your driver at the meeting point in your confirmation; the driver tracks your flight.',
    '<strong>Bus:</strong> from Cancún, get to the downtown ADO station first and buy a ticket to Bacalar.',
    'In Bacalar, most hotels sit along the lagoon shore; give the driver your exact address or the hotel\'s map pin.'])
c += h2('Which option should you choose?') + ul([
    '<strong>Family or group with luggage:</strong> a private minivan from Cancún or Tulum, one vehicle for everyone and no changes.',
    '<strong>Budget traveler with a backpack:</strong> the ADO bus from Cancún.',
    '<strong>Shortest journey:</strong> a flight to Chetumal, if the connection works for you.'])
c += h2('What it costs for a family of four') + p('Four ADO tickets from Cancún come to about MXN 2,700 plus the ride from the airport to the bus station. Our minivan from Cancún Airport is USD 555 for the whole family, door to door, and from Tulum airport USD 457.')
c += LATE
c += h2('Going back to the airport') + p('From Bacalar to Cancún, leave at least 7 hours before an international flight: 4 hours on the road plus check-in, and the highway has roadworks and military checkpoints that slow traffic. To Tulum airport, allow about 5.5 hours.')
c += p('See prices and book on our ' + lnk('cancun-airport-transportation', 'Cancun Airport Transportation') + ' and ' + lnk('tulum-airport-transportation', 'Tulum Airport Transportation') + ' pages.' + PER)
c += faq('getting to Bacalar', [
    ('What is the closest airport to Bacalar?', 'Chetumal (CTM), about 40 km away. Tulum (TQO) and Cancún (CUN) have more international flights.'),
    ('How long is the drive from Cancún Airport to Bacalar?', 'About 4 hours for roughly 346 km.'),
    ('How much is the bus from Cancún to Bacalar?', 'ADO fares start at about MXN 680 for a trip of 5 hours 20 minutes to 5 hours 45 minutes.'),
    ('How much is a private transfer from Cancún Airport to Bacalar?', 'USD 555 per minivan with Airport Transportation, one way (December 2026).'),
    ('Is Tulum airport better than Cancún for Bacalar?', 'Yes if your airline flies there: the drive is about 2.5 hours instead of 4.')])
c += src([('GeckoRoutes: Cancún to Bacalar (bus times and fares; Chetumal airport)', 'https://www.geckoroutes.com/mexico/cancun-to-bacalar/'),
          ('Tren Maya (official)', 'https://www.trenmaya.gob.mx/')])
P.append(dict(id=1410, old_att=4806, title='Getting to Bacalar: Cancún, Tulum or Chetumal Airport',
    excerpt='Which airport for Bacalar: Chetumal (40 min), Tulum (2.5 h) or Cancún (4 h). The ADO bus from MXN 680 and private transfers from USD 438 per vehicle.',
    image=img('cancun-airport-to-bacalar-lagoon', 'Bacalar lagoon of seven colors',
        'Photorealistic wide photo of a calm lagoon with bands of turquoise and deep blue water, a wooden pier, mangroves and palm trees, soft afternoon light, no text, no logos, no visible faces.'),
    inline=img('bacalar-lagoon-arrival', 'Arriving at the Bacalar lagoon'), content=c))

# ---------- Cali (1389) ----------
c = p('<strong>Quick answer:</strong> Cali\'s Alfonso Bonilla Aragón airport (CLO) is not in Cali but near Palmira, about 20 km from the city. The drive takes 30–45 minutes to the north of Cali (Granada) and longer to the south. Official taxis charge a set fare from the taxi stand, ride apps such as Uber, DiDi and InDrive work with pickups outside the taxi area, and daytime minibuses go to the Cali bus terminal. A private car booked ahead is the easiest choice for late flights and for the south of the city.')
c += upd()
c += h2('Cali Airport (CLO) to your hotel at a glance') + tbl(['Option', 'Price', 'Where', 'Best for'], [
    ['Official taxi', 'Set fare by zone; confirm before you leave', 'Taxi stand outside arrivals', 'Walk-up rides'],
    ['Uber, DiDi, InDrive', 'Varies with demand', 'Outside the taxi area', 'App users with light bags'],
    ['Minibus to the bus terminal', 'Lowest price', 'Outside arrivals, daytime', 'Backpackers, then taxi or MIO'],
    ['Private transfer', 'Fixed price per vehicle, shown before you book', 'Driver meets you at arrivals', 'Late flights, families, south Cali']])
c += h2('Official taxis') + p('Taxis wait at the official stand outside the arrivals hall and charge a set fare into Cali by area. Confirm the amount before you leave the stand and keep some Colombian pesos in cash, as not every taxi takes cards. Expect 30–45 minutes to Granada and the north, 35–50 minutes to San Antonio and the centre, and 45–60 minutes to Ciudad Jardín and the south, more at rush hour or in heavy rain.') + FIG
c += h2('Ride apps') + p('Uber, DiDi and InDrive all operate in Cali. At the airport the pickup point is usually outside the official taxi area, so you may need to walk a short way with your bags. Prices move with demand.')
c += h2('Minibuses') + p('In the daytime, minibuses run from the airport to Cali\'s main bus terminal (Terminal de Transportes). From there you continue by taxi or on the MIO bus system. It is the cheapest way, but with luggage and two legs it takes the longest.')
c += h2('From your gate to your ride, step by step') + ol([
    'Collect your bags and clear customs if you arrive from abroad.',
    'Change or withdraw a little cash in pesos at the airport ATMs for tips and small payments.',
    '<strong>Taxi:</strong> go to the official stand and confirm the fare to your area.',
    '<strong>App:</strong> follow the app to the pickup point outside the taxi area.',
    '<strong>Private transfer:</strong> your driver meets you in arrivals with your name on a sign and tracks your flight.'])
c += h2('Best option by area') + tbl(['Where you are staying', 'Approx. time by car', 'Best option'], [
    ['Granada and the north', '30–45 min', 'Taxi, app or private car'],
    ['San Antonio and the centre', '35–50 min', 'Taxi or private car'],
    ['Ciudad Jardín and the south', '45–60 min', 'Private car booked ahead'],
    ['Palmira', '15–20 min', 'Taxi']])
c += h2('What it costs for a family of four') + p('A family usually fits in one taxi with two suitcases; with more luggage you need a larger vehicle, which taxis at the stand cannot always provide. A private van booked ahead takes everyone and the bags in one vehicle at a fixed price.')
c += LATE
c += h2('Going back to the airport') + p('Allow about an hour from Cali to the airport, more at rush hour, and be there 2 hours before a domestic flight and 3 hours before an international one.')
c += p('See prices and book on our ' + lnk('cali-airport-transportation', 'Cali Airport Transportation') + ' page.' + PER)
c += faq('Cali Airport transportation', [
    ('How far is Cali airport from the city?', 'About 20 km. It is near Palmira, and the drive takes 30–45 minutes to the north of Cali.'),
    ('Do taxis at Cali airport have fixed prices?', 'The official stand works with set fares by area. Confirm the amount before leaving.'),
    ('Is there Uber at Cali airport?', 'Yes, along with DiDi and InDrive. Pickups are usually outside the taxi area.'),
    ('Is there a bus from Cali airport to the city?', 'Daytime minibuses run to the Cali bus terminal, where you continue by taxi or MIO.'),
    ('How early should I leave Cali for the airport?', 'Allow about an hour on the road plus 2 hours before domestic and 3 hours before international flights.')])
c += src([('Colombia Move: Cali airport transfers (taxi, apps, minibuses, drive times)', 'https://colombiamove.com/en/airport-transfers/cali')])
P.append(dict(id=1389, old_att=4614, title='Cali Airport (CLO) to the City: Taxi, Apps, Bus or Car',
    excerpt='Getting from Cali Alfonso Bonilla Aragón airport (CLO) in Palmira to Cali: official taxis with set fares, Uber and DiDi, minibuses and private cars.',
    image=img('cali-airport-clo-to-cali-city', 'Cali, Colombia, at dusk with the hills behind',
        'Photorealistic wide photo of the city of Cali, Colombia at dusk, low-rise buildings and palm trees with green Andean hills behind, a dark sedan on a tree-lined avenue, no text, no logos, no visible faces.'),
    inline=img('cali-alfonso-bonilla-aragon-airport', 'Cali Alfonso Bonilla Aragón airport'), content=c))

# ---------- Porto Alegre (1129) ----------
c = p('<strong>Quick answer:</strong> Porto Alegre\'s Salgado Filho airport (POA) is only about 9 km from downtown, around 15 minutes by car outside rush hour. A taxi or a 99 or Uber ride is the usual way in. The Aeromóvel people mover that linked the terminal to the Trensurb metro has been closed since the May 2024 floods; its reconstruction started on 23 September 2026 and is planned to take about a year. City buses leave from outside arrivals.')
c += upd()
c += h2('Porto Alegre Airport (POA) to your hotel at a glance') + tbl(['Option', 'Price', 'Where', 'Best for'], [
    ['Taxi (airport cooperative)', 'Check the fare at the counter', 'Arrivals, Terminal 1', 'Walk-up rides'],
    ['99 or Uber', 'Varies with demand', 'App pickup area', 'App users'],
    ['City bus', 'Low cash fare', 'In front of arrivals', 'Light bags, budget'],
    ['Private transfer', 'Fixed price per vehicle, shown before you book', 'Driver meets you in arrivals', 'Families, late flights, Gramado and the Serra']])
c += h2('Taxis and ride apps') + p('Airport taxis are run by a cooperative with a counter in arrivals at Terminal 1, where you can check the fare to your area. 99 and Uber also serve the airport. The drive is short: about 15 minutes to the Centro Histórico and about 10 minutes to Moinhos de Vento, more at peak times.') + FIG
c += h2('Trensurb and the Aeromóvel') + p('Before the 2024 floods, the free Aeromóvel shuttle carried passengers from the terminal to Trensurb\'s Aeroporto station, from where trains reach Mercado (downtown) in about 20 minutes. The Aeromóvel has been out of service since 3 May 2024, when water reached its technical rooms. Trensurb signed the order to rebuild it on 23 September 2026, with about 12 months of work planned. Until it reopens, reaching the metro from the terminal means extra handling with bags, so most travelers take a car.')
c += h2('Buses') + p('City buses leave from in front of the arrivals area towards downtown and the south of the city, paid on board. Check current lines and fares in the local transit app before you travel; they changed after the floods.')
c += h2('From your gate to your ride, step by step') + ol([
    'Collect your bags in Terminal 1 arrivals.',
    '<strong>Taxi:</strong> check the fare at the cooperative counter and take the next car.',
    '<strong>99 or Uber:</strong> follow the app to the pickup area.',
    '<strong>Private transfer:</strong> your driver meets you in arrivals with your name on a sign and tracks your flight.'])
c += h2('Best option by area') + tbl(['Where you are staying', 'Approx. distance', 'Best option'], [
    ['Centro Histórico', 'about 9 km', 'Taxi, app or private car'],
    ['Moinhos de Vento', 'about 5.5 km', 'Taxi or app'],
    ['Gramado and Canela (Serra Gaúcha)', 'about 120 km', 'Private car booked ahead']])
c += h2('What it costs for a family of four') + p('The ride downtown is short, so a taxi or app car is good value for a family with two suitcases. For more luggage, or the two-hour drive up to Gramado, a private van booked ahead carries everyone in one vehicle at a fixed price.')
c += LATE
c += h2('Going back to the airport') + p('Allow 20–40 minutes from downtown depending on traffic, and be at the airport 2 hours before a domestic flight and 3 hours before an international one.')
c += p('See prices and book on our ' + lnk('porto-alegre-airport-transportation', 'Porto Alegre Airport Transportation') + ' page.' + PER)
c += faq('Porto Alegre Airport transportation', [
    ('How far is Porto Alegre airport from downtown?', 'About 9 km, roughly 15 minutes by car outside rush hour.'),
    ('Is the Aeromóvel to the metro working?', 'No. It has been closed since the May 2024 floods; reconstruction began on 23 September 2026 with about 12 months of work planned.'),
    ('Is there Uber at Porto Alegre airport?', 'Yes, Uber and 99 both serve the airport.'),
    ('How do I get from Porto Alegre airport to Gramado?', 'By car it is about 120 km. A private transfer booked ahead is the simplest with luggage.'),
    ('How early should I get to Porto Alegre airport?', '2 hours before domestic and 3 hours before international flights.')])
c += src([('Trensurb: Aeromóvel reconstruction begins (Sept 2026)', 'https://www.gov.br/trensurb/pt-br/sistema-aeromovel-da-trensurb-entra-em-fase-de-reconstrucao'),
          ('Pontos pra Voar: Porto Alegre airport to downtown (distances, taxi cooperative)', 'https://pontospravoar.com/como-aeroporto-porto-alegre-centro-cidade/')])
P.append(dict(id=1129, old_att=2377, title='Porto Alegre Airport (POA) to Downtown: Taxi, App, Car',
    excerpt='Getting from Porto Alegre Salgado Filho airport (POA) to downtown, Moinhos de Vento and Gramado: taxis, 99 and Uber, buses, and the Aeromóvel status.',
    image=img('porto-alegre-airport-poa-to-downtown', 'Porto Alegre waterfront on the Guaíba at sunset',
        'Photorealistic wide photo of a city waterfront on a wide calm river at sunset with a promenade and modern buildings, a dark sedan on the riverside road, no text, no logos, no visible faces.'),
    inline=img('porto-alegre-salgado-filho-airport', 'Porto Alegre Salgado Filho airport'), content=c))

# ---------- Brasília (1139) ----------
c = p('<strong>Quick answer:</strong> Brasília International Airport (BSB) is about 14 km from the hotel sectors and 11 km from the Plano Piloto bus station. A taxi costs about R$33–50 and takes 20–30 minutes off-peak; Uber and 99 economy rides are about R$20–37 in normal hours. The executive bus 113 (R$12, cash, Monday to Saturday) serves the Setor Hoteleiro Norte and Sul, and city bus 102 goes to the Rodoviária. There is no metro to the airport.')
c += upd()
c += h2('Brasília Airport (BSB) to your hotel at a glance') + tbl(['Option', 'Price', 'Time', 'Best for'], [
    ['Executive bus 113', 'R$12, cash', '40–60 min', 'Hotel sectors, light bags'],
    ['City bus 102', 'About R$3.50–5', 'Up to an hour', 'Rodoviária, budget'],
    ['Taxi', 'About R$33–50', '20–30 min off-peak', 'Walk-up rides'],
    ['Uber or 99', 'About R$20–37 economy (normal hours)', '20–30 min off-peak', 'App users'],
    ['Private transfer', 'Fixed price per vehicle, shown before you book', '20–30 min', 'Families, groups, late flights']])
c += h2('Buses') + p('The <strong>executive bus 113</strong> (also 113.1 and 113.2) costs R$12, cash only, and runs Monday to Saturday but not on public holidays. It serves the Setor Hoteleiro Norte and Sul, where most business hotels are. City line <strong>102</strong> goes to the Rodoviária do Plano Piloto for about R$3.50–5 and line 30 runs to W3. Buses take 40–60 minutes.') + FIG
c += h2('Taxis and ride apps') + p('A taxi to the hotel sectors runs about R$33–50 in normal conditions; the prepaid executive taxi costs more. Uber and 99 economy rides are about R$20–37 outside peak hours and R$40–45 at busy times, and surge pricing can push them higher. App pickups are at the Praça Pick Up. Expect 20–30 minutes by car off-peak and 40 minutes or more at weekday rush hours.')
c += h2('From your gate to your ride, step by step') + ol([
    'Collect your bags in the arrivals hall.',
    '<strong>Bus:</strong> walk out to the bus stops in front of the terminal and have cash for the fare.',
    '<strong>Taxi:</strong> use the taxi rank outside arrivals.',
    '<strong>Uber or 99:</strong> follow the signs to the Praça Pick Up.',
    '<strong>Private transfer:</strong> your driver meets you in arrivals with your name on a sign and tracks your flight.'])
c += h2('Best option by area') + tbl(['Where you are staying', 'Approx. distance', 'Best option'], [
    ['Setor Hoteleiro Sul and Norte', 'about 14 km', 'Bus 113, taxi or app'],
    ['Esplanada dos Ministérios', 'about 13 km', 'Taxi, app or private car'],
    ['Asa Sul and Asa Norte', '10–18 km', 'Taxi or app'],
    ['Lago Sul', 'about 8 km', 'Taxi or app']])
c += h2('What it costs for a family of four') + p('Four bus tickets on the 113 come to R$48, cash, but only Monday to Saturday. One taxi at about R$33–50 is usually cheaper for a family and goes door to door. A private van booked ahead fits more luggage and waits if your flight is delayed.')
c += LATE
c += h2('Going back to the airport') + p('Allow 30 minutes from the hotel sectors off-peak and 45 minutes or more at rush hour, and be at the airport 2 hours before domestic and 3 hours before international flights.')
c += p('See prices and book on our ' + lnk('brasilia-airport-transportation', 'Brasilia Airport Transportation') + ' page.' + PER)
c += faq('Brasília Airport transportation', [
    ('How much is a taxi from Brasília airport to the hotel sectors?', 'About R$33–50 in normal conditions.'),
    ('Is there a bus from Brasília airport to the hotels?', 'Yes, executive bus 113 (R$12, cash) serves the Setor Hoteleiro Norte and Sul, Monday to Saturday.'),
    ('Does the metro go to Brasília airport?', 'No, the metro does not serve the airport.'),
    ('Where is the Uber pickup at Brasília airport?', 'At the Praça Pick Up, signposted from arrivals.'),
    ('How long is the drive from BSB to the city?', '20–30 minutes off-peak, 40 minutes or more at weekday rush hours.')])
c += src([('Lorenzigo: Brasília airport to downtown (updated Sept 2026)', 'https://lorenzigo.com/brasilia-airport-to-downtown/')])
P.append(dict(id=1139, old_att=2454, title='Brasília Airport (BSB) to the City: Bus 113, Taxi, Uber',
    excerpt='Getting from Brasília airport (BSB) to the hotel sectors and the Esplanada: executive bus 113 for R$12, taxis about R$33–50, Uber and 99, and private cars.',
    image=img('brasilia-airport-bsb-to-city', 'Brasília modernist buildings under a wide sky',
        'Photorealistic wide photo of a modernist city with white curved concrete buildings, wide lawns and a long avenue under a big blue sky, a dark sedan on the avenue, no text, no logos, no visible faces.'),
    inline=img('brasilia-international-airport-arrivals', 'Brasília International Airport'), content=c))
