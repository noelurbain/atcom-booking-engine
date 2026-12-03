"""Batch 1, round 2 (3 Dec 2026): deeper sections inserted before the FAQ of each post.
Only facts already checked (official pages) or plain arithmetic on them; distances are approximate road distances."""
import json, os
D = os.path.dirname(__file__) or '.'

def steps(items):
    return '<ol>' + ''.join('<li>' + i + '</li>' for i in items) + '</ol>'
def area_table(rows):
    return ('<table><thead><tr><th>Where you are staying</th><th>Approx. distance</th><th>Best option</th></tr></thead><tbody>'
            + ''.join('<tr><td>%s</td><td>%s</td><td>%s</td></tr>' % r for r in rows) + '</tbody></table>')
def family(rows, note):
    return ('<h2>What it costs for a family of four</h2><table><thead><tr><th>Option</th><th>Total for 4 people, one way</th></tr></thead><tbody>'
            + ''.join('<tr><td>%s</td><td>%s</td></tr>' % r for r in rows) + '</tbody></table><p>' + note + '</p>')
BACK_US = ("<h2>Going back to the airport</h2><p>Airlines advise arriving about 2 hours before a domestic flight and 3 hours before an international one. "
           "Add the drive time from your hotel plus a margin for traffic, and more on Friday afternoons and holiday weekends. "
           "If you book a private car for the return, the pickup time is set when you book and the driver comes to your door.</p>")
LATE = ("<h2>Late arrivals, accessibility and car seats</h2><ul>"
        "<li><strong>Late flights:</strong> buses stop at night; taxis and rideshares keep running but queues and surge prices are common after big arrival waves. A pre-booked car waits even if your flight is late, because the driver tracks it.</li>"
        "<li><strong>Wheelchairs:</strong> ask for a wheelchair-accessible taxi at the taxi stand, or say so when you book a private car so the right vehicle is sent.</li>"
        "<li><strong>Car seats:</strong> taxis and rideshares do not supply them. When you book a private transfer, add child or booster seats so they are fitted before you arrive.</li></ul>")

X = {}
X[1234] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Follow the signs to Baggage Claim, on the lower level of the main terminal.",
  "<strong>Taxi:</strong> go out to the outer curb and look for Zone 1. Tell the driver your address; inside the I-277 loop the fare is the $32 flat rate plus the $2.50 airport fee.",
  "<strong>Sprinter bus:</strong> follow the Ground Transportation signs to the CATS stop and pay with the CATS Pass app, a contactless card or exact cash ($2.50).",
  "<strong>Uber or Lyft:</strong> take your bags up to the Departures (ticketing) level and wait in the inner lanes, Zones 1–3, before you request the car.",
  "<strong>Private transfer:</strong> your driver waits in the arrivals hall with a name sign and walks you to the car."]) +
 area_table([
  ("Uptown (inside I-277)", "about 7 miles", "$32 taxi flat rate, or the Sprinter if you travel light"),
  ("South End", "about 7 miles", "Taxi or rideshare; Sprinter + LYNX Blue Line if you travel light"),
  ("SouthPark", "about 11 miles", "Private car or rideshare (taxi is metered outside Uptown)"),
  ("Ballantyne", "about 18 miles", "Private car with a fixed price"),
  ("Concord / Charlotte Motor Speedway", "about 25 miles", "Private car with a fixed price"),
  ("Lake Norman (Cornelius, Davidson, Mooresville)", "about 25–35 miles", "Private car with a fixed price")]) +
 family([("CATS Sprinter bus", "$10 (4 × $2.50)"), ("Taxi to Uptown", "$34.50 ($32 + $2.50 fee) for the cab"),
         ("Uber / Lyft", "App price, one car (an XL if you have 4 large suitcases)"), ("Private transfer", "One price for the vehicle, set when you book")],
        "For four people going to Uptown, the taxi flat rate is hard to beat on price; the bus only makes sense with carry-ons. For anywhere outside Uptown, where the taxi switches to the meter, a fixed-price car removes the guesswork.") +
 LATE + BACK_US)

X[1224] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Follow the signs to Baggage Claim and the Grand Lobby.",
  "<strong>Taxi, Uber or Lyft:</strong> walk to the Ground Transportation Center on Level 1 of Terminal Garage 2, about five minutes. Taxis to downtown or Gaylord Opryland charge the $30 flat rate.",
  "<strong>WeGo bus:</strong> follow the Ground Transportation signs to the bus stop and check the departure time in the WeGo app.",
  "<strong>Private transfer:</strong> your driver meets you inside with a name sign."]) +
 area_table([
  ("Downtown / Broadway / SoBro", "about 10 miles", "$30 taxi flat rate"),
  ("Gaylord Opryland / Music Valley", "about 8 miles", "$30 taxi flat rate"),
  ("The Gulch, Midtown, Music Row", "about 10–12 miles", "Taxi (metered) or rideshare"),
  ("East Nashville", "about 8–10 miles", "Taxi or rideshare"),
  ("Franklin / Brentwood", "about 20–25 miles", "Private car with a fixed price"),
  ("Murfreesboro", "about 25–30 miles", "Private car with a fixed price")]) +
 family([("Taxi to downtown", "$30 for the cab"), ("Taxi elsewhere (meter)", "$9 + $2.50 per mile + $2 for each extra passenger"),
         ("Uber / Lyft", "App price, often an XL for 4 with luggage"), ("Private transfer", "One price for the vehicle, set when you book")],
        "For four people going downtown or to Opryland, the $30 flat rate is the simplest deal. Groups of six or more, and anyone going to Franklin or Murfreesboro, usually do better with one van at a fixed price.") +
 LATE + BACK_US)

X[1197] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags at baggage claim in your terminal (A, C, D or E). From Terminal B South, take the Skyway to Terminal A or C first.",
  "<strong>Bus 500 to downtown:</strong> go to Terminal E, Level 2, door E201. Buses leave every 30 minutes, 5:30 am to 8 pm, $4.50.",
  "<strong>Bus 102:</strong> baggage claim level, south side of Terminal C. Have $1.25 in exact cash.",
  "<strong>Taxi:</strong> doors A-115, C-105 or E-103 outside baggage claim.",
  "<strong>Uber or Lyft:</strong> the Ride App zones at doors A-114, C-103/C-104 or Terminal E Level 2, Zone 5.",
  "<strong>Private transfer:</strong> your driver meets you inside the terminal."]) +
 area_table([
  ("Downtown / George R. Brown Convention Center", "about 23 miles", "Bus 500, or a taxi (about $58)"),
  ("The Galleria / Uptown Houston", "about 25 miles", "Private car or rideshare"),
  ("Texas Medical Center / NRG", "about 30 miles", "Private car with a fixed price"),
  ("The Woodlands", "about 20 miles", "Private car or rideshare"),
  ("Katy / Energy Corridor", "about 35 miles", "Private car with a fixed price"),
  ("Galveston cruise port", "about 75 miles", "Private car or van with a fixed price")]) +
 family([("METRO Bus 500", "$18 (4 × $4.50)"), ("METRO Bus 102", "$5 (4 × $1.25, cash)"),
         ("Taxi to downtown", "about $58 for the cab"), ("Private transfer", "One price for the vehicle, set when you book")],
        "For four people the taxi to downtown costs about three times the Bus 500 total, but it goes to your door and runs at any hour. For the Medical Center, Katy or the Galveston cruise port, a fixed price avoids a long, metered ride in Houston traffic.") +
 LATE + BACK_US)

X[1430] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "After passport control and baggage claim in Terminal A, walk out into the arrivals hall.",
  "<strong>Airport taxi:</strong> follow the taxi signs to the rank outside arrivals. Larger vans are available for families.",
  "<strong>Uber or Careem:</strong> request in the app and follow it to the pickup point at Terminal A.",
  "<strong>Bus:</strong> follow the bus signs to the stops outside Terminal A and check the route in the official transport app.",
  "<strong>Private transfer:</strong> your driver waits in the arrivals hall with a name sign."]) +
 area_table([
  ("Yas Island (Ferrari World, Yas Waterworld, Yas Marina)", "about 10 km", "Taxi or private car"),
  ("Saadiyat Island (Louvre Abu Dhabi, beach resorts)", "about 30 km", "Taxi or private car"),
  ("Downtown and the Corniche", "about 30 km", "Taxi (about AED 70–80) or private car"),
  ("Al Maryah and Al Reem Islands", "about 30 km", "Taxi or private car"),
  ("Al Ain", "about 150 km", "Private car with a fixed price"),
  ("Dubai (Marina, Downtown)", "about 120–150 km", "Private car with a fixed price")]) +
 family([("Airport taxi to the city", "about AED 70–80 for the cab"), ("Airport taxi to Yas Island", "AED 20 + AED 1.82 per km, a short ride"),
         ("Uber / Careem", "App price, one car or a larger vehicle"), ("Private transfer", "One price for the vehicle, set when you book")],
        "For a family, a taxi or a private car costs far less per person than four bus fares add up to in time and effort. For Al Ain or Dubai, a fixed price for the vehicle is the clear choice.") +
 LATE.replace("buses stop at night; ", "") +
 "<h2>Going back to the airport</h2><p>Airlines advise arriving about 3 hours before an international flight. From Dubai, allow at least 90 minutes on the road, more at rush hour. A pre-booked car picks you up at your hotel at the time you choose.</p>")

X[1512] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags on the arrivals (ground) level.",
  "<strong>Taxi:</strong> go out to the taxi stand outside baggage claim and give the dispatcher your address; zone flat fares apply to some areas.",
  "<strong>Metrorail:</strong> follow the signs to the MIA Mover, ride it to the Miami Intermodal Center and take the Orange Line ($2.25).",
  "<strong>Uber or Lyft:</strong> go to the level and door number shown in your app (level 1 arrivals or level 2 departures).",
  "<strong>Private transfer:</strong> your driver meets you inside with a name sign."]) +
 area_table([
  ("Downtown and Brickell", "about 8 miles", "Metrorail ($2.25) or a private car from USD 94"),
  ("PortMiami cruise terminals", "about 9 miles", "Private car from USD 94 (luggage-friendly)"),
  ("Miami Beach / South Beach", "about 12 miles", "Taxi or a private car from USD 107"),
  ("Coral Gables and Coconut Grove", "about 6 miles", "Private car from USD 88"),
  ("Key Biscayne", "about 15 miles", "Private car from USD 125"),
  ("Fort Lauderdale and Port Everglades", "about 30 miles", "Private car from USD 150")]) +
 family([("Metrorail (Downtown/Brickell only)", "$9 (4 × $2.25)"), ("Taxi", "Meter or zone fare for the cab, plus the $2 airport fee"),
         ("Uber / Lyft", "App price; surges when cruise ships dock"), ("Private car to Miami Beach", "USD 107 for a sedan, USD 219 for a minivan")],
        "A standard sedan takes up to three people with normal luggage; with four people and big suitcases, choose the minivan. On cruise days, booking ahead avoids the rideshare surge at PortMiami.") +
 LATE + BACK_US)

X[1308] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags in Terminal 1 or Terminal 2.",
  "<strong>Route 992:</strong> go up to the elevated platform at your terminal; buses run every 15 minutes, 4:30 am to 1 am. Tap a contactless card to pay.",
  "<strong>The Flyer (free):</strong> wait at the transportation island outside your terminal for the shuttle to Old Town Transit Center.",
  "<strong>Taxi, Uber or Lyft:</strong> follow the ground transportation signs to the transportation islands.",
  "<strong>Private transfer:</strong> your driver meets you inside."]) +
 area_table([
  ("Downtown, Gaslamp, Little Italy, Convention Center", "about 3 miles", "Route 992 or a short taxi/rideshare"),
  ("Old Town", "about 3 miles", "The free Flyer shuttle"),
  ("Coronado", "about 9 miles", "Taxi, rideshare or private car"),
  ("Mission Bay / Pacific Beach", "about 8 miles", "Taxi or rideshare"),
  ("La Jolla", "about 13 miles", "Private car or rideshare"),
  ("Del Mar, Carlsbad, Rancho Santa Fe", "about 20–35 miles", "Private car from USD 214")]) +
 family([("Route 992", "4 regular MTS fares (tap to pay)"), ("The Flyer to Old Town", "Free"),
         ("Taxi / rideshare to downtown", "A short metered or app fare for one car"), ("Private car to Carlsbad", "From USD 214 for a sedan, USD 250 for an SUV")],
        "Downtown is so close that a taxi or rideshare is cheap for a family. The longer trips north, to Del Mar, Carlsbad and Rancho Santa Fe, are where a fixed price for the vehicle pays off.") +
 LATE + BACK_US)

X[1264] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags; everything is on level 1, outside baggage claim.",
  "<strong>Taxi:</strong> go to the cab stand outside on level 1. To anywhere in New Orleans: $36 for one or two people, $14 each for three or more, plus $1 per bag.",
  "<strong>Airport Shuttle:</strong> look for the white vans with yellow lettering outside baggage claim ($30 one way).",
  "<strong>Uber or Lyft:</strong> the rideshare area on level 1 outside baggage claim; Lyft also runs a Fast Match line.",
  "<strong>RTA 202 Airport Express:</strong> follow the bus signs ($1.25).",
  "<strong>Private transfer:</strong> your driver meets you inside."]) +
 area_table([
  ("French Quarter", "about 15 miles", "Taxi ($36 for 1–2) or a private car from USD 159"),
  ("CBD and Warehouse District", "about 14 miles", "Taxi, the 202 bus, or a private car from USD 159"),
  ("Garden District and Uptown", "about 15 miles", "Taxi or a private car from USD 159"),
  ("Metairie", "about 7 miles", "Taxi or a private car from USD 159"),
  ("Port of New Orleans cruise terminals", "about 16 miles", "Private car from USD 159 (luggage-friendly)")]) +
 family([("Taxi", "$56 (4 × $14) plus $1 per bag"), ("Airport Shuttle", "$120 (4 × $30)"),
         ("Uber / Lyft", "$36 minimum, usually more for an XL"), ("Private car", "From USD 159 sedan, USD 203 minivan")],
        "For a family of four, the taxi ($56 plus bags) is usually the cheapest door-to-door option. The shared shuttle costs more for four people than the taxi. A private minivan is worth it for big groups, cruise luggage or a wedding party.") +
 LATE + BACK_US)

X[1235] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags on the lower level.",
  "<strong>Taxi:</strong> go to the taxi and shared-ride booths outside baggage claim; no reservation needed.",
  "<strong>Uber or Lyft:</strong> once at the curb, request your ride and wait at the \"App-Based Rides Service\" signs, poles 1 and 2.",
  "<strong>Hotel shuttle:</strong> go up to the north upper level departure curb.",
  "<strong>Private transfer:</strong> your driver meets you inside."]) +
 area_table([
  ("Downtown / Southbank", "about 13–15 miles", "Taxi or rideshare"),
  ("San Marco and Riverside", "about 15–18 miles", "Taxi or rideshare"),
  ("Jacksonville Beach, Neptune Beach, Atlantic Beach", "about 25–30 miles", "Private car with a fixed price"),
  ("Ponte Vedra / TPC Sawgrass", "about 30–35 miles", "Private car with a fixed price"),
  ("Amelia Island / Fernandina Beach", "about 25 miles", "Private car with a fixed price"),
  ("St. Augustine", "about 55 miles", "Private car with a fixed price")]) +
 family([("Taxi to downtown", "Metered fare for one cab"), ("Uber / Lyft", "App price, an XL with big luggage"),
         ("Private car to the Beaches", "One price for the vehicle, set when you book")],
        "Downtown is a short ride. The Beaches, Ponte Vedra, Amelia Island and St. Augustine are long metered trips, where a fixed price for the vehicle is easier to budget.") +
 LATE + BACK_US)

X[1177] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "PSP's terminal is small; baggage claim is a short walk from the gates.",
  "<strong>Taxi:</strong> go to the ground transportation area outside baggage claim and confirm the price before you leave (some taxis offer a $25 flat fare for eligible trips).",
  "<strong>Uber or Lyft:</strong> walk to the south end of the terminal, commercial lane.",
  "<strong>SunLine bus:</strong> walk to El Cielo & Kirk Douglas Way, or Tahquitz Canyon Way & Civic Drive.",
  "<strong>Private transfer:</strong> your driver meets you inside."]) +
 area_table([
  ("Downtown Palm Springs", "about 2 miles", "Taxi (ask for the flat fare) or rideshare"),
  ("Cathedral City / Rancho Mirage", "about 8–12 miles", "Taxi, rideshare or private car"),
  ("Palm Desert", "about 15 miles", "Private car or rideshare"),
  ("Indian Wells / La Quinta (PGA West)", "about 20–25 miles", "Private car with a fixed price"),
  ("Indio (Coachella and Stagecoach)", "about 25 miles", "Private van with a fixed price")]) +
 family([("Taxi to downtown Palm Springs", "A short ride; $25 flat with some taxis"), ("Uber / Lyft", "App price; very high on festival weekends"),
         ("Private van to La Quinta or Indio", "One price for the vehicle, set when you book")],
        "Downtown Palm Springs is so close that a taxi is the obvious choice. Golf groups and festival-goers heading down the valley save time and surge pricing with a van booked ahead.") +
 LATE + BACK_US)

X[1168] = (
 "<h2>From your gate to your ride, step by step</h2>" + steps([
  "Collect your bags on the lower level (baggage claim).",
  "<strong>Route 20 bus:</strong> the stop is just outside baggage claim; tap a card or phone to pay $1.25.",
  "<strong>Uber, Lyft or taxi:</strong> walk to the Red Garage, take the tram from its first floor and get off under the Consolidated Rental Car Facility, where rideshares and taxis pick up.",
  "<strong>Private transfer:</strong> your driver meets you inside the terminal."]) +
 area_table([
  ("Downtown / 6th Street / Convention Center", "about 8 miles", "Route 20, rideshare or taxi"),
  ("South Congress (SoCo)", "about 8 miles", "Rideshare, taxi or private car"),
  ("University of Texas / Moody Center", "about 10 miles", "Route 20 or rideshare"),
  ("The Domain", "about 18 miles", "Private car or rideshare"),
  ("Circuit of the Americas", "about 6 miles", "Private car booked ahead on race days"),
  ("Round Rock / Georgetown", "about 25–35 miles", "Private car with a fixed price")]) +
 family([("CapMetro Route 20", "$5 (4 × $1.25)"), ("Uber / Lyft", "App price; surges at SXSW, ACL and F1"),
         ("Taxi", "Metered fare for one cab"), ("Private transfer", "One price for the vehicle, set when you book")],
        "On a normal day a rideshare or taxi is quick and reasonable for four people. During SXSW, Austin City Limits, the Formula 1 weekend at Circuit of the Americas and UT home games, booking a car ahead avoids long lines and surge prices.") +
 LATE + BACK_US)

for pid, extra in X.items():
    json.dump({'id': pid, 'extra': extra}, open(os.path.join(D, 'x%d.json' % pid), 'w'), ensure_ascii=False)
json.dump(list(X.keys()), open(os.path.join(D, 'xindex.json'), 'w'))
print({k: len(v.split()) for k, v in X.items()})
