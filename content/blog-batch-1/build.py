"""Batch 1 of the blog clean-up (3 Dec 2026): ten kept posts rewritten with checked facts.
Writes one JSON per post: id, title, excerpt, content (with {{INLINE}} where the renamed old image goes),
the new featured image (OpenAI prompt, SEO file name, ALT) and the old image to keep under an SEO name."""
import json, os

UPD = '<p><em>Updated December 2026. Fares and pickup points were checked on the official airport and transit websites listed at the end; they can change, so check again close to your trip.</em></p>'
FIG = '{{INLINE}}'
def faq(title, items):
    out = '<h2>FAQ: ' + title + '</h2>'
    for q, a in items:
        out += '<h3>' + q + '</h3><p>' + a + '</p>'
    return out
def src(items):
    return '<h2>Sources</h2><ul>' + ''.join("<li><a href='%s' rel='noopener'>%s</a></li>" % (u, t) for t, u in items) + '</ul>'
def table(rows):
    h = '<table><thead><tr><th>Option</th><th>Price (one way)</th><th>Where to catch it</th><th>Best for</th></tr></thead><tbody>'
    return h + ''.join('<tr>' + ''.join('<td>' + c + '</td>' for c in r) + '</tr>' for r in rows) + '</tbody></table>'
def private(city, url, extra=''):
    return ('<h2>Private transfer: a car waiting for you</h2>'
            '<p>A private transfer is a car or van for your party only, at a price per vehicle (not per person) fixed before you fly. '
            'The driver tracks your flight, waits if you land late and takes you to the door of your hotel, rental or office. '
            'It costs more than the bus for one person, but for a family, a group or anyone with a lot of luggage it often costs about the same as a taxi or rideshare, without the queue or the surge price.</p>'
            + extra +
            "<p>See vehicles and book on our <a href='" + url + "'>" + city + " Airport Transportation</a> page. Free cancellation up to 24 hours before pickup.</p>")

posts = []

# 1. Charlotte (merges 1226 into it)
posts.append(dict(
 id=1234, merge=[1226], old_att=3246,
 title='Charlotte Airport (CLT) to Uptown: Taxi, Bus and Car',
 excerpt='How to get from Charlotte Douglas Airport (CLT) to Uptown and beyond: the $32 flat taxi fare, the $2.50 Sprinter bus, rideshare pickup and private cars.',
 image=dict(filename='charlotte-airport-clt-to-uptown-charlotte', alt='Charlotte Uptown skyline seen from the road from Charlotte Douglas International Airport',
  prompt='Photorealistic wide photo of the Charlotte, North Carolina Uptown skyline at golden hour, seen from a highway with a dark private sedan in the foreground lane, clean modern look, no text, no logos, no people faces.'),
 inline=dict(filename='charlotte-douglas-airport-ground-transportation', alt='Ground transportation at Charlotte Douglas International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Charlotte Douglas International Airport (CLT) is about 7 miles from Uptown. The cheapest way in is the CATS Sprinter (Route 5) bus for <strong>$2.50</strong>. A taxi to Uptown inside the I-277 loop is a <strong>$32 flat fare plus a $2.50 airport fee</strong>. Uber and Lyft use app prices that change with demand, and a private car booked ahead gives you a fixed price per vehicle with the driver waiting.</p>"
 + UPD +
 "<h2>CLT to Uptown Charlotte at a glance</h2>"
 + table([
  ['CATS Sprinter (Route 5) bus', '$2.50 per person', 'Lower level, outside baggage claim', 'Solo travelers with light bags'],
  ['Taxi (flat rate)', '$32 to Uptown + $2.50 airport fee', 'Arrivals level, outer curb, Zone 1', 'Walk-up rides to Uptown, up to 4 people'],
  ['Taxi (short trips)', '$16 within 3 miles of CLT + $2.50 fee', 'Arrivals level, outer curb, Zone 1', 'Airport hotels'],
  ['Uber / Lyft', 'App price, changes with demand', 'Departures (upper) level, inner lanes, Zones 1–3', 'App users with little luggage'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Families, groups, early or late flights'],
 ]) +
 "<h2>CATS Sprinter bus (Route 5)</h2>"
 "<p>The Sprinter is Charlotte Area Transit System's airport bus. It runs between CLT and the Charlotte Transportation Center in Uptown, next to the LYNX Blue Line light rail, for <strong>$2.50</strong>. Buses leave about every 15 minutes on weekdays and every 20 minutes on weekends, from roughly 5:30 am (6:00 am at weekends) until after 1:00 am. Pay with the CATS Pass app, a contactless card or cash (exact change).</p>"
 "<p>It is the best value if you travel light and your hotel is near the Transportation Center. With big suitcases, or if your hotel is in SouthPark, Ballantyne or Lake Norman, you will need a second ride from Uptown.</p>"
 "<h2>Taxis from Charlotte Airport</h2>"
 "<p>Taxis wait on the arrivals and baggage claim level, outer curb, Zone 1, daily from 5 am to midnight. The airport sets the fares:</p>"
 "<ul><li><strong>$32 flat</strong> to Uptown, inside the I-277 loop.</li><li><strong>$16 flat</strong> for trips within a 3-mile radius of CLT.</li><li>Everywhere else on the meter: $3.50 to start, $0.70 per 1/5 mile and $0.70 per minute when stopped.</li><li>A <strong>$2.50 airport fee</strong> is added to every trip.</li></ul>"
 "<p>Wheelchair-accessible taxis can be called through the Parking Dispatch Office at 704-359-4038.</p>"
 + FIG +
 "<h2>Uber and Lyft at CLT</h2>"
 "<p>Rideshare pickups are on the <strong>departures (ticketing) level, upper level, inner lanes, Zones 1–3</strong>, not at baggage claim. Collect your bags first, go up one level and then request the car, so the driver is not kept waiting. Prices change with demand: after a bank of evening arrivals or a Panthers game, expect a higher quote than the taxi flat rate.</p>"
 + private('Charlotte', '/charlotte-airport-transportation/',
   "<p>It is a good fit for trips beyond Uptown, where the taxi goes on the meter: SouthPark, Ballantyne, Concord and the Charlotte Motor Speedway, Lake Norman, or a family visit in the suburbs.</p>") +
 "<h2>Which option should you choose?</h2>"
 "<ul><li><strong>One person, one bag, staying Uptown:</strong> the Sprinter for $2.50.</li><li><strong>Two to four people to Uptown:</strong> the $32 taxi flat rate is simple and predictable.</li><li><strong>Outside Uptown, a group, child seats or a late flight:</strong> a private car with a fixed price.</li></ul>"
 + faq('Charlotte Airport transportation', [
  ('How much is a taxi from Charlotte Airport to Uptown?', 'A $32 flat fare to anywhere inside the I-277 loop, plus a $2.50 airport fee, according to the airport (December 2026).'),
  ('Is there a bus from CLT to Uptown Charlotte?', 'Yes. The CATS Sprinter (Route 5) runs to the Charlotte Transportation Center for $2.50, about every 15 minutes on weekdays and 20 minutes at weekends.'),
  ('Where do I meet Uber or Lyft at Charlotte Airport?', 'On the departures (ticketing) level, upper level, inner lanes, Zones 1 to 3.'),
  ('How far is Charlotte Airport from Uptown?', 'About 7 miles, usually 15 to 25 minutes by road outside rush hour.'),
  ('Can I book a ride back to the airport?', 'Yes. Book a round trip or a separate ride to CLT on our Charlotte Airport Transportation page; the price is per vehicle and fixed when you book.'),
 ]) +
 src([('Charlotte Douglas International Airport: Taxis and taxi rates', 'https://www.cltairport.com/to-and-from/taxis-and-taxi-rates/'),
      ('Visit Charlotte: CLT Airport to Uptown', 'https://charlottevacations.com/getting-around/airport-to-uptown/')])
 )))

# 2. Nashville (merges 1217)
posts.append(dict(
 id=1224, merge=[1217], old_att=3220,
 title='Nashville Airport (BNA) to Downtown: Every Option',
 excerpt='Getting from Nashville International Airport (BNA) to downtown and Opryland: the $30 flat taxi, WeGo bus, Uber and Lyft pickup, and private cars.',
 image=dict(filename='nashville-airport-bna-to-downtown-nashville', alt='Downtown Nashville skyline and the Cumberland River at dusk',
  prompt='Photorealistic wide photo of downtown Nashville, Tennessee skyline at dusk across the Cumberland River, a dark SUV driving on a bridge in the foreground, no text, no logos, no visible faces.'),
 inline=dict(filename='nashville-international-airport-ground-transportation', alt='Ground transportation at Nashville International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Nashville International Airport (BNA) is about 10 miles from downtown. Taxis charge a <strong>$30 flat fare</strong> to downtown Nashville and to Gaylord Opryland. The WeGo bus is the cheapest option, Uber and Lyft leave from the Ground Transportation Center in Terminal Garage 2, and a private car gives you a fixed price per vehicle with a driver waiting.</p>"
 + UPD +
 "<h2>BNA to downtown Nashville at a glance</h2>"
 + table([
  ['WeGo bus', 'Standard WeGo fare', 'Airport bus stop (follow Ground Transportation signs)', 'Solo travelers, light bags'],
  ['Taxi (flat rate)', '$30 to downtown or Gaylord Opryland', 'Ground Transportation Center', 'Walk-up rides to downtown'],
  ['Taxi (meter)', '$9 + $2.50 per mile, $2 per extra passenger', 'Ground Transportation Center', 'Other neighborhoods'],
  ['Uber / Lyft', 'App price, changes with demand', 'Ground Transportation Center, Level 1, Terminal Garage 2', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Families, groups, bachelorette parties'],
 ]) +
 "<h2>Taxis from Nashville Airport</h2>"
 "<p>The Metro Nashville taxi rules give a <strong>$30 flat rate</strong> from the airport to downtown Nashville and to the Gaylord Opryland Resort &amp; Convention Center. Other trips run on the meter: <strong>$9 base fare plus $2.50 per mile</strong>, with $2 for each additional passenger going to the same place. Taxis load at the Ground Transportation Center, a short walk from baggage claim.</p>"
 "<h2>Uber and Lyft at BNA</h2>"
 "<p>Rideshare cars pick up at the <strong>Ground Transportation Center on Level 1 of Terminal Garage 2</strong>, about a five-minute walk from the Grand Lobby. On Friday and Saturday afternoons, when Broadway fills with weekend groups, app prices often jump above the taxi flat rate.</p>"
 + FIG +
 "<h2>WeGo Public Transit</h2>"
 "<p>WeGo runs a bus between the airport and downtown Nashville at the standard WeGo fare, the cheapest way in. It is slower than a car and best for one person with a carry-on. Check the WeGo website or app for the current route and times before you fly.</p>"
 + private('Nashville', '/nashville-airport-transportation/',
   "<p>Nashville is a group city: bachelorette and bachelor weekends, family reunions, concerts. A minivan or Sprinter for the whole party, with room for every bag and the price fixed in advance, is often cheaper per person than two rideshares at surge prices.</p>") +
 "<h2>Which option should you choose?</h2>"
 "<ul><li><strong>Solo with a carry-on:</strong> WeGo.</li><li><strong>Two to four people to downtown or Opryland:</strong> the $30 taxi flat rate.</li><li><strong>A group of six or more, or a weekend arrival:</strong> a private van booked ahead.</li></ul>"
 + faq('Nashville Airport transportation', [
  ('How much is a taxi from Nashville Airport to downtown?', 'A $30 flat rate to downtown Nashville or Gaylord Opryland (December 2026). Other trips cost $9 plus $2.50 per mile.'),
  ('Where is the Uber and Lyft pickup at BNA?', 'At the Ground Transportation Center on Level 1 of Terminal Garage 2, about five minutes on foot from the Grand Lobby.'),
  ('How far is Nashville Airport from Broadway?', 'About 10 miles, usually 15 to 25 minutes by car outside rush hour.'),
  ('Can a private van take a big group from BNA?', 'Yes. Minivans and larger vans take groups with all their luggage at one price for the vehicle.'),
  ('Can I book a ride back to BNA?', 'Yes, book a round trip or a separate departure ride on our Nashville Airport Transportation page.'),
 ]) +
 src([('Nashville International Airport: Ground Transportation', 'https://www.flynashville.com/ground-transportation'),
      ('WeGo Public Transit: Nashville Airport', 'https://www.wegotransit.com/ride/transit-services/airport/')])
 )))

# 3. Houston IAH
posts.append(dict(
 id=1197, merge=[], old_att=2949,
 title='Houston IAH to Downtown: Taxi, Bus 500 and Car Service',
 excerpt='Getting from Houston Bush Airport (IAH) to downtown: METRO Bus 500 for $4.50, the $1.25 Bus 102, taxis from about $58, rideshare zones and private cars.',
 image=dict(filename='houston-iah-airport-to-downtown-houston', alt='Downtown Houston skyline from the freeway at sunset',
  prompt='Photorealistic wide photo of the downtown Houston, Texas skyline at sunset seen from a freeway, a black sedan in the foreground lane, no text, no logos, no visible faces.'),
 inline=dict(filename='houston-george-bush-airport-ground-transportation', alt='Ground transportation at Houston George Bush Intercontinental Airport'),
 content=(
 "<p><strong>Quick answer:</strong> George Bush Intercontinental Airport (IAH) is about 23 miles north of downtown Houston. The new <strong>METRO Bus 500 IAH Downtown Direct</strong> costs <strong>$4.50</strong> and runs every 30 minutes to the George R. Brown Convention Center. A taxi to downtown costs <strong>about $58</strong>, rideshares use app prices, and a private car gives you a fixed price for the whole vehicle.</p>"
 + UPD +
 "<h2>IAH to downtown Houston at a glance</h2>"
 + table([
  ['METRO Bus 500 IAH Downtown Direct', '$4.50', 'Terminal E, Level 2, door E201', 'Convention Center and downtown hotels'],
  ['METRO Bus 102 Bush Airport Express', '$1.25 cash only, no change', 'Baggage claim level, south side of Terminal C', 'Lowest price, plenty of time (50–90 min)'],
  ['Taxi', 'About $58 to downtown', 'Outside baggage claim (A-115, C-105, E-103)', 'Walk-up rides'],
  ['Uber / Lyft', 'App price, changes with demand', '\"Ride App\" zones outside baggage claim', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Families, groups, Galveston cruises'],
 ]) +
 "<h2>METRO Bus 500: the direct bus</h2>"
 "<p>Bus 500 runs non-stop between IAH and the George R. Brown Convention Center, seven days a week, every 30 minutes from 5:30 am to 8 pm, for <strong>$4.50</strong>. Board at Terminal E, Level 2, door E201. It is the easiest public option for downtown hotels and conventions.</p>"
 "<h2>METRO Bus 102: the cheapest ride</h2>"
 "<p>Bus 102 (Bush Airport Express) costs <strong>$1.25, cash only</strong>, and drivers do not give change. It stops along the way and takes <strong>50 to 90 minutes</strong> to the downtown METRO station. Board on the baggage claim level, south side of Terminal C.</p>"
 + FIG +
 "<h2>Taxis and rideshares at IAH</h2>"
 "<p>Taxis wait outside baggage claim: Terminal A south side (door A-115), Terminal C south side (door C-105) and Terminal E west side (door E-103). Visit Houston puts the fare to downtown at <strong>about $58</strong> on the meter. Uber and Lyft pick up in the \"Ride App\" zones: Terminal A west side (door A-114), Terminal C south side (doors C-103 and C-104) and Terminal E west side, Level 2, Zone 5. From Terminal B South, take the Skyway to Terminal A or C first.</p>"
 + private('Houston', '/houston-airport-transportation/',
   "<p>Houston is spread out: the Galleria, the Texas Medical Center, The Woodlands, Katy and the Galveston cruise port are all long drives on the meter. A fixed price for the vehicle removes the surprise at the end.</p>") +
 "<h2>Which option should you choose?</h2>"
 "<ul><li><strong>Downtown or the Convention Center, light bags, daytime:</strong> Bus 500.</li><li><strong>Tight budget, no rush:</strong> Bus 102 with exact cash.</li><li><strong>Galleria, Medical Center, Galveston or a group:</strong> a private car.</li></ul>"
 + faq('Houston IAH transportation', [
  ('How much is a taxi from IAH to downtown Houston?', 'About $58 on the meter, according to Visit Houston (December 2026).'),
  ('Is there a direct bus from IAH to downtown?', 'Yes. METRO Bus 500 IAH Downtown Direct runs every 30 minutes, 5:30 am to 8 pm, for $4.50, from Terminal E, Level 2, door E201.'),
  ('Where do Uber and Lyft pick up at IAH?', 'In the Ride App zones outside baggage claim: Terminal A west side, Terminal C south side and Terminal E west side, Level 2, Zone 5.'),
  ('How far is IAH from downtown Houston?', 'About 23 miles, often 35 to 60 minutes depending on traffic.'),
  ('Do you also serve Hobby Airport (HOU)?', 'Yes. Choose Hobby on our Houston Airport Transportation page.'),
 ]) +
 src([('Houston Airports: IAH public bus transportation', 'https://fly2houston.com/iah/ground-transportation/shuttles-and-buses/public-bus-transportation/'),
      ('Visit Houston: How to get from IAH to downtown Houston', 'https://visithoustontexas.com/wc26/plan-your-trip/iah-to-downtown/')])
 )))

# 4. Abu Dhabi
posts.append(dict(
 id=1430, merge=[], old_att=5000,
 title='Abu Dhabi Airport (AUH) to the City: Taxi, Bus or Car',
 excerpt='Getting from Zayed International Airport (AUH) to Abu Dhabi city, Yas and Saadiyat: official airport taxi fares, buses, Uber and Careem, and private transfers.',
 image=dict(filename='abu-dhabi-airport-auh-to-abu-dhabi-city', alt='Abu Dhabi Corniche skyline seen from the road at sunset',
  prompt='Photorealistic wide photo of the Abu Dhabi Corniche skyline at sunset seen from a wide road, a white luxury van driving in the foreground, no text, no logos, no visible faces.'),
 inline=dict(filename='zayed-international-airport-abu-dhabi-transport', alt='Transport at Zayed International Airport, Abu Dhabi'),
 content=(
 "<p><strong>Quick answer:</strong> Zayed International Airport (AUH) is about 30 km from downtown Abu Dhabi and the Corniche. Official airport taxis start at an <strong>AED 20 flagfall plus AED 1.82 per km</strong>, about <strong>AED 70–80</strong> to the city. Public buses are the cheapest way, Uber and Careem work through their apps, and a private transfer gives you a fixed price per vehicle with the driver waiting in arrivals.</p>"
 + UPD +
 "<h2>AUH to Abu Dhabi at a glance</h2>"
 + table([
  ['Airport taxi', 'AED 20 + AED 1.82/km (about AED 70–80 to the city)', 'Taxi rank outside arrivals, Terminal A', 'Walk-up rides, any hour'],
  ['Public bus', 'Abu Dhabi bus fare', 'Bus stops outside Terminal A', 'Solo travelers, light bags'],
  ['Uber / Careem', 'App price', 'App pickup point at Terminal A', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you in arrivals', 'Families, groups, Yas and Saadiyat hotels, Dubai'],
 ]) +
 "<h2>Airport taxis</h2>"
 "<p>Abu Dhabi Mobility sets the airport taxi fares: an <strong>AED 20 flagfall</strong> from the airport, <strong>AED 1.82 per km</strong> and AED 0.50 per minute of waiting, day and night, plus a booking fee of AED 4 (AED 5 at night) when you book. Visit Abu Dhabi puts a ride into the city at about AED 70–80. Larger airport vans are available for families and run on the same per-km rate.</p>"
 "<h2>Public buses</h2>"
 "<p>Public buses connect Terminal A with central Abu Dhabi and are by far the cheapest option. They take longer and have limited luggage space, so they suit one person with a carry-on. Check routes and times in the official Abu Dhabi transport app or at the information desk in arrivals.</p>"
 + FIG +
 "<h2>Uber and Careem</h2>"
 "<p>Both apps operate in Abu Dhabi. Follow the app's directions to the pickup point at Terminal A. Prices move with demand, and late at night or on busy holiday weekends they can be higher than the taxi.</p>"
 + private('Abu Dhabi', '/abu-dhabi-airport-transportation/',
   "<p>It is especially useful for Yas Island, Saadiyat Island and the beach resorts, for hotels in Al Ain, or for a ride on to Dubai, where a fixed price for the whole van avoids a long metered fare.</p>") +
 "<h2>Which option should you choose?</h2>"
 "<ul><li><strong>Solo, light bags:</strong> the public bus.</li><li><strong>Two to four people to the city:</strong> an airport taxi on the meter.</li><li><strong>Family, group, Yas or Saadiyat, or on to Dubai:</strong> a private transfer with a fixed price.</li></ul>"
 + faq('Abu Dhabi Airport transportation', [
  ('How much is a taxi from Abu Dhabi Airport to the city?', 'Airport taxis start at AED 20 plus AED 1.82 per km; Visit Abu Dhabi estimates AED 70–80 to the city (December 2026).'),
  ('Which terminal does Abu Dhabi Airport use?', 'All flights use Terminal A at Zayed International Airport.'),
  ('Do Uber and Careem work at AUH?', 'Yes, both operate in Abu Dhabi; follow the app to the pickup point.'),
  ('How far is the airport from Yas Island?', 'Yas Island is close to the airport, roughly 10 to 15 minutes by car; the city center and Corniche are about 30 km away.'),
  ('Can I book a transfer from AUH to Dubai?', 'Yes. Ask for Dubai on our Abu Dhabi Airport Transportation page; the price is per vehicle and fixed when you book.'),
 ]) +
 src([('Abu Dhabi Mobility: Taxi fares', 'https://admobility.gov.ae/en/taxi-fares'),
      ('Visit Abu Dhabi: Taxis', 'https://visitabudhabi.ae/en/plan-your-trip/around-the-emirate/taxis')])
 )))

# 5. Miami (merges 1503) — live prices
posts.append(dict(
 id=1512, merge=[1503], old_att=5706,
 title='Miami Airport (MIA) to Miami Beach and Downtown',
 excerpt='Every way from Miami International Airport (MIA) to Miami Beach, Brickell and PortMiami: Metrorail for $2.25, taxis, rideshare, and private cars from USD 94.',
 image=dict(filename='miami-airport-mia-to-miami-beach', alt='Causeway from Miami to Miami Beach with the ocean and skyline',
  prompt='Photorealistic wide photo of a causeway leading to Miami Beach, Florida on a sunny day, turquoise water, palm trees, a black SUV on the road, no text, no logos, no visible faces.'),
 inline=dict(filename='miami-international-airport-ground-transportation', alt='Ground transportation at Miami International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> from Miami International Airport (MIA), Metrorail's Orange Line costs <strong>$2.25</strong> and reaches downtown and Brickell in 20–35 minutes, but does not go to Miami Beach. Taxis run on the meter or on posted zone fares plus a $2 airport fee, rideshares use app prices, and a private car booked with Airport Transportation starts at <strong>USD 94 per car to Downtown and Brickell</strong> and <strong>USD 107 to Miami Beach</strong>.</p>"
 "<p><em>Updated December 2026. Transit and taxi rates were checked on the official websites listed at the end; our prices are the live prices on our Miami booking page on 3 December 2026.</em></p>"
 "<h2>MIA to Miami Beach and Downtown at a glance</h2>"
 + table([
  ['Metrorail Orange Line', '$2.25', 'MIA Station via the MIA Mover', 'Downtown and Brickell, light bags'],
  ['Taxi', 'Meter or posted zone fare + $2 airport fee', 'Arrivals (ground) level, outside baggage claim', 'Walk-up rides'],
  ['Uber / Lyft', 'App price, changes with demand', 'Arrivals (level 1) or departures (level 2), per the app', 'App users'],
  ['Private transfer', 'From USD 94 (sedan, Downtown & Brickell); USD 107 to Miami Beach', 'Driver meets you inside', 'Families, cruises, groups'],
 ]) +
 "<h2>Metrorail from MIA</h2>"
 "<p>Take the MIA Mover from the terminal to the Miami Intermodal Center and board the Metrorail <strong>Orange Line</strong>. A ride costs <strong>$2.25</strong> and takes about 20–35 minutes to Government Center, Downtown and Brickell. Metrorail does not reach Miami Beach, so beach hotels need a bus or car from downtown.</p>"
 "<h2>Taxis from Miami Airport</h2>"
 "<p>Taxis wait on the arrivals (ground) level outside baggage claim. On the meter, Miami-Dade rates are $2.95 for the first 1/6 mile, $0.85 for each additional 1/6 mile up to one mile and $0.55 per 1/6 mile after that, plus $0.40 per minute of waiting and a <strong>$2 airport fee</strong>; the minimum fare from MIA is $15 and SUVs and vans add 30%. Zone flat fares apply to some areas, including parts of Miami Beach: the dispatcher at the taxi stand tells you the fare for your address before you leave.</p>"
 + FIG +
 "<h2>Uber and Lyft at MIA</h2>"
 "<p>Ride-app pickups are on the first level (arrivals) and the second level (departures); your app shows the door number. Expect surge prices when several cruise ships dock or big events end.</p>"
 "<h2>Private transfer prices from MIA</h2>"
 "<p>Live prices on our Miami booking page (one way, per vehicle, December 2026):</p>"
 "<table><thead><tr><th>Destination</th><th>Standard sedan</th><th>Minivan</th></tr></thead><tbody>"
 "<tr><td><a href='/miami-airport-to-downtown-miami-brickell/'>Downtown Miami &amp; Brickell</a></td><td>USD 94</td><td>USD 188</td></tr>"
 "<tr><td><a href='/miami-airport-to-portmiami/'>PortMiami cruise terminals</a></td><td>USD 94</td><td>USD 188</td></tr>"
 "<tr><td><a href='/miami-airport-to-miami-beach/'>Miami Beach</a></td><td>USD 107</td><td>USD 219</td></tr>"
 "<tr><td><a href='/miami-airport-to-coral-gables-coconut-grove/'>Coral Gables &amp; Coconut Grove</a></td><td>USD 88</td><td>USD 182</td></tr>"
 "<tr><td><a href='/miami-airport-to-key-biscayne/'>Key Biscayne</a></td><td>USD 125</td><td>USD 244</td></tr>"
 "<tr><td><a href='/miami-airport-to-fort-lauderdale/'>Fort Lauderdale &amp; Port Everglades</a></td><td>USD 150</td><td>USD 300</td></tr>"
 "</tbody></table>"
 + private('Miami', '/miami-airport-transportation/',
   "<p>Cruise passengers heading to PortMiami with several suitcases, and families going to Miami Beach or Key Biscayne, get a car for the whole party at the price shown above.</p>") +
 faq('Miami Airport transportation', [
  ('How much is a private car from MIA to Miami Beach?', 'From USD 107 per standard sedan and USD 219 per minivan, one way, on our live prices (December 2026).'),
  ('Does Metrorail go from Miami Airport to Miami Beach?', 'No. The Orange Line runs to Downtown and Brickell for $2.25; for Miami Beach you need a bus, taxi or car from there.'),
  ('How do I get from MIA to the cruise port?', 'By taxi, rideshare or a private car; ours starts at USD 94 per sedan to the PortMiami terminals.'),
  ('Where are taxis at Miami Airport?', 'On the arrivals (ground) level outside baggage claim.'),
  ('Can I book a ride back to MIA?', 'Yes, book a round trip or a separate airport ride on our Miami Airport Transportation page.'),
 ]) +
 src([('Miami International Airport: Taxicabs and shuttles', 'https://www.miami-airport.com/taxicabs-shuttles.asp'),
      ('Miami-Dade County: Taxicab rates', 'https://www.miamidade.gov/transit/library/taxi-cab-rates.pdf')])
 )))

# 6. San Diego — live price north county only
posts.append(dict(
 id=1308, merge=[], old_att=3928,
 title='San Diego Airport (SAN) to Downtown: Bus 992, Taxi, Car',
 excerpt='How to get from San Diego International Airport (SAN) to downtown, the Gaslamp and North County: MTS Route 992, the free Flyer shuttle, taxis, rideshare and private cars.',
 image=dict(filename='san-diego-airport-san-to-downtown-san-diego', alt='San Diego bay and downtown skyline near the airport',
  prompt='Photorealistic wide photo of the San Diego, California downtown skyline across the bay on a sunny day, palm trees and a dark sedan on a waterfront road, no text, no logos, no visible faces.'),
 inline=dict(filename='san-diego-international-airport-transportation', alt='Transportation at San Diego International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> San Diego International Airport (SAN) is only about 3 miles from downtown. <strong>MTS Route 992</strong> runs every 15 minutes from both terminals and takes about 15 minutes to Santa Fe Depot. The free <strong>Flyer</strong> shuttle goes to the Old Town Transit Center for trolley connections. Taxis and rideshares are quick for downtown, and a private car is the easy choice for La Jolla, Del Mar, Carlsbad and the rest of North County.</p>"
 + UPD +
 "<h2>SAN to downtown San Diego at a glance</h2>"
 + table([
  ['MTS Route 992', 'Regular MTS fare (tap to pay)', 'Elevated platform at both terminals', 'Downtown, Gaslamp, trolley connections'],
  ['The Flyer shuttle', 'Free', 'Terminal transportation islands', 'Old Town and the trolley'],
  ['Taxi', 'Metered fare', 'Transportation islands outside baggage claim', 'Short walk-up rides'],
  ['Uber / Lyft', 'App price', 'Designated rideshare area (follow signs)', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'North County, La Jolla, families'],
 ]) +
 "<h2>MTS Route 992</h2>"
 "<p>Route 992 stops on the elevated platform at both airport terminals and runs <strong>every 15 minutes, 4:30 am to 1 am</strong>, reaching Santa Fe Depot in about 15 minutes. Downtown it stops at Broadway &amp; Kettner, with connections to the UC San Diego Blue Line, the Orange Line and the Green Line trolleys and to Rapid 215, 225 and 235. Pay by tapping a contactless card or phone, or with a PRONTO card.</p>"
 "<h2>The Flyer: free shuttle to Old Town</h2>"
 "<p>The free, electric Flyer shuttle links Terminal 1, Terminal 2 and the Old Town Transit Center, where you can catch the trolley and Coaster trains. It picks up at the terminal transportation islands and has luggage racks.</p>"
 + FIG +
 "<h2>Taxis and rideshares</h2>"
 "<p>Because downtown is so close, a taxi or rideshare to the Gaslamp, Little Italy or the Convention Center is a short ride. Follow the ground transportation signs to the taxi and rideshare areas outside baggage claim.</p>"
 + private('San Diego', '/san-diego-airport-transportation/',
   "<p>Our live price to Del Mar, Carlsbad, Poway and Rancho Santa Fe starts at <strong>USD 214</strong> per standard sedan and USD 250 per premium SUV (one way, December 2026), a fixed price for a long drive that is expensive on the meter.</p>") +
 faq('San Diego Airport transportation', [
  ('Is there a bus from San Diego Airport to downtown?', 'Yes. MTS Route 992 runs every 15 minutes from both terminals and takes about 15 minutes to Santa Fe Depot.'),
  ('Is the airport shuttle to Old Town free?', 'Yes. The Flyer is a free shuttle between the terminals and the Old Town Transit Center.'),
  ('How far is San Diego Airport from downtown?', 'About 3 miles, usually 10 to 15 minutes by car.'),
  ('How much is a private car from SAN to Carlsbad or Del Mar?', 'From USD 214 per standard sedan, one way, on our live prices (December 2026).'),
  ('Can I book a ride back to SAN?', 'Yes, book a round trip or a separate airport ride on our San Diego Airport Transportation page.'),
 ]) +
 src([('San Diego International Airport: Public transportation', 'https://www.san.org/To-From/Public-Transportation'),
      ('MTS: Getting to the airport', 'https://www.sdmts.com/getting-around/airport')])
 )))

# 7. New Orleans — live prices
posts.append(dict(
 id=1264, merge=[], old_att=3467,
 title='New Orleans Airport (MSY) to the French Quarter',
 excerpt='From Louis Armstrong New Orleans Airport (MSY) to the French Quarter and downtown: $36 taxi, $1.25 bus, shuttle, rideshare rules and private cars from USD 159.',
 image=dict(filename='new-orleans-airport-msy-to-french-quarter', alt='Balconies in the French Quarter of New Orleans',
  prompt='Photorealistic wide photo of a French Quarter street in New Orleans with iron-lace balconies and hanging plants in warm afternoon light, a black sedan parked at the curb, no text, no logos, no visible faces.'),
 inline=dict(filename='louis-armstrong-new-orleans-airport-transportation', alt='Transportation at Louis Armstrong New Orleans International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> from Louis Armstrong New Orleans International Airport (MSY) to the French Quarter, a taxi costs <strong>$36 for one or two people</strong> or $14 per person for three or more, plus $1 per bag. The RTA Airport Express (202) costs <strong>$1.25</strong>. Uber and Lyft have a $36 minimum into Orleans Parish. A private car booked with Airport Transportation starts at <strong>USD 159 per vehicle</strong>.</p>"
 "<p><em>Updated December 2026. Taxi, bus and shuttle fares were checked on the official sites listed at the end; our prices are the live prices on our New Orleans booking page on 3 December 2026.</em></p>"
 "<h2>MSY to the French Quarter at a glance</h2>"
 + table([
  ['RTA Airport Express (202)', '$1.25', 'Airport bus stop', 'Solo travelers, light bags'],
  ['Airport Shuttle', '$30 per person ($56 round trip)', 'Outside baggage claim, white vans', 'Solo travelers, set schedule'],
  ['Taxi', '$36 for 1–2 people, $14 each for 3+, $1 per bag', 'Level 1 cab stand', 'Walk-up rides'],
  ['Uber / Lyft', '$36 minimum to Orleans Parish', 'Level 1, outside baggage claim', 'App users'],
  ['Private transfer', 'From USD 159 per vehicle', 'Driver meets you inside', 'Groups, cruises, weddings'],
 ]) +
 "<h2>Taxis from MSY</h2>"
 "<p>The cab stand is outside on level 1. The city-regulated fare to anywhere in New Orleans is <strong>$36 for one or two passengers</strong> or <strong>$14 per person for three or more</strong>, plus $1 per bag. It is the simplest option for two people with normal luggage.</p>"
 "<h2>RTA Airport Express and the shuttle</h2>"
 "<p>The RTA <strong>202 Airport Express</strong> runs from the airport to downtown along Poydras Street for <strong>$1.25</strong>. The shared Airport Shuttle costs <strong>$30 one way or $56 round trip per person</strong>, leaves about every 30 minutes from 5:55 am to 10 pm and includes three bags per passenger; book the return at least 24 hours ahead.</p>"
 + FIG +
 "<h2>Uber and Lyft at MSY</h2>"
 "<p>Rideshares pick up on level 1 outside baggage claim. Trips that start or end in Orleans Parish have a <strong>$36 minimum</strong>, so for one or two people the taxi is usually the same price or cheaper.</p>"
 "<h2>Private transfer prices from MSY</h2>"
 "<p>Live prices on our New Orleans booking page (one way, per vehicle, December 2026): French Quarter from <strong>USD 159</strong> in a sedan, USD 203 in a minivan, USD 208 in a luxury SUV and USD 348 in a minibus; the same sedan price applies to the CBD and Warehouse District, the Garden District and Uptown, Metairie and the cruise terminals. A Lincoln stretch limousine is available from USD 380.</p>"
 + private('New Orleans', '/new-orleans-airport-transportation/',
   "<p>For wedding groups, Mardi Gras weekends and cruise passengers with several suitcases, one van for everyone at a fixed price avoids splitting into several cabs.</p>") +
 faq('New Orleans Airport transportation', [
  ('How much is a taxi from New Orleans Airport to the French Quarter?', '$36 for one or two passengers, or $14 per person for three or more, plus $1 per bag (December 2026).'),
  ('Is there a bus from MSY to downtown New Orleans?', 'Yes, the RTA 202 Airport Express runs to downtown along Poydras Street for $1.25.'),
  ('Why does Uber cost at least $36 from MSY?', 'Rideshare trips that start or end in Orleans Parish have a $36 minimum fare.'),
  ('How much is a private car from MSY to the French Quarter?', 'From USD 159 per sedan, one way, on our live prices (December 2026).'),
  ('Can I get from MSY to the cruise terminal?', 'Yes, by taxi or a private car; our sedan price to the Port of New Orleans cruise terminals starts at USD 159.'),
 ]) +
 src([('New Orleans & Company: Airport transportation', 'https://neworleans.com/plan/transportation/airport-shuttle')])
 )))

# 8. Jacksonville
posts.append(dict(
 id=1235, merge=[], old_att=3290,
 title='Jacksonville Airport (JAX) to Downtown and the Beaches',
 excerpt='Getting from Jacksonville International Airport (JAX) to downtown, the Beaches and St. Augustine: where to find taxis and rideshares, shuttles and private cars.',
 image=dict(filename='jacksonville-airport-jax-to-jacksonville-beach', alt='Jacksonville Beach at sunrise with the pier',
  prompt='Photorealistic wide photo of Jacksonville Beach, Florida at sunrise with a long fishing pier, dunes and sea oats, a dark SUV parked on the beach road, no text, no logos, no visible faces.'),
 inline=dict(filename='jacksonville-international-airport-ground-transportation', alt='Ground transportation at Jacksonville International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Jacksonville International Airport (JAX) is about 15 minutes from downtown and roughly 40–50 minutes from Jacksonville Beach, Neptune Beach and Atlantic Beach. Taxis and app rides leave from the lower arrival curb outside baggage claim. For the Beaches, Ponte Vedra or St. Augustine, a private car with a fixed price per vehicle avoids a long metered ride.</p>"
 + UPD +
 "<h2>JAX ground transportation at a glance</h2>"
 + table([
  ['Taxi', 'Metered fare', 'Lower level, outside baggage claim', 'Downtown, walk-up rides'],
  ['Uber / Lyft', 'App price', 'Lower arrival curb, poles 1 and 2', 'App users'],
  ['Hotel shuttles', 'Check with your hotel', 'North upper level, departure curb', 'Airport-area hotels'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Beaches, St. Augustine, families'],
 ]) +
 "<h2>Taxis and shared rides</h2>"
 "<p>Taxi, limousine and shared-ride booths are on the <strong>lower level outside baggage claim</strong>; no reservation is needed for arriving passengers. Downtown is about a 15-minute drive. Rides to the Beaches are much longer on the meter, so ask for an estimate before you leave.</p>"
 "<h2>Uber and Lyft at JAX</h2>"
 "<p>Request your ride once you are at the curb. App drivers pick up at the signs for <strong>\"App-Based Rides Service\" on the lower arrival curb at poles 1 and 2</strong>, near baggage claim. Check that the car and driver match the app before you get in.</p>"
 + FIG +
 "<h2>Hotel shuttles</h2>"
 "<p>Airport-area hotel shuttles pick up at the <strong>north upper level departure curb</strong>. Check with your hotel for times.</p>"
 + private('Jacksonville', '/jacksonville-airport-transportation/',
   "<p>It is the easy choice for Jacksonville Beach, Ponte Vedra, Amelia Island and St. Augustine, for golf groups heading to TPC Sawgrass, and for families with car seats and beach gear.</p>") +
 faq('Jacksonville Airport transportation', [
  ('How far is Jacksonville Airport from downtown?', 'About 15 minutes by car, according to Visit Jacksonville.'),
  ('Where do I meet Uber or Lyft at JAX?', 'At the App-Based Rides Service signs on the lower arrival curb, poles 1 and 2, near baggage claim.'),
  ('Where are taxis at Jacksonville Airport?', 'At the booths on the lower level outside baggage claim; no reservation is needed.'),
  ('Can I get a private car from JAX to St. Augustine?', 'Yes, ask for St. Augustine on our Jacksonville Airport Transportation page; the price is per vehicle and fixed when you book.'),
  ('Can I book a ride back to JAX?', 'Yes, book a round trip or a separate airport ride on the same page.'),
 ]) +
 src([('Jacksonville International Airport: Ground transportation', 'https://www.flyjacksonville.com/content.aspx?id=13'),
      ('Visit Jacksonville: Transportation', 'https://www.visitjacksonville.com/travel-tools/transportation/')])
 )))

# 9. Palm Springs
posts.append(dict(
 id=1177, merge=[], old_att=2768,
 title='Palm Springs Airport (PSP): Getting to Your Hotel',
 excerpt='From Palm Springs International Airport (PSP) to downtown Palm Springs, Palm Desert, La Quinta and Indio: taxis, rideshare pickup, SunLine buses and private cars.',
 image=dict(filename='palm-springs-airport-psp-to-palm-springs', alt='Palm Springs street with palm trees and mountains',
  prompt='Photorealistic wide photo of a Palm Springs, California street lined with tall palm trees and the San Jacinto mountains behind, mid-century modern buildings, a dark SUV on the road, no text, no logos, no visible faces.'),
 inline=dict(filename='palm-springs-international-airport-transportation', alt='Transportation at Palm Springs International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Palm Springs International Airport (PSP) is only a couple of miles from downtown Palm Springs. Some taxis offer a <strong>$25 flat fare</strong> for eligible trips, including airport fees; confirm with the driver first. Uber and Lyft pick up at the south end of the terminal, SunLine buses stop a short walk away, and a private car is the easy way to Palm Desert, La Quinta, Indian Wells or the Coachella and Stagecoach festivals in Indio.</p>"
 + UPD +
 "<h2>PSP ground transportation at a glance</h2>"
 + table([
  ['Taxi', 'Some taxis: $25 flat for eligible trips, incl. fees', 'Ground transportation area outside baggage claim', 'Downtown Palm Springs'],
  ['Uber / Lyft', 'App price', 'South end of the terminal, commercial lane', 'App users'],
  ['SunLine bus', 'SunLine fare', 'El Cielo & Kirk Douglas Way, or Tahquitz Canyon Way & Civic Dr', 'Budget, light bags'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Down-valley resorts, festivals, groups'],
 ]) +
 "<h2>Taxis at PSP</h2>"
 "<p>Licensed taxis pick up in the <strong>ground transportation area outside baggage claim</strong>. According to the airport, some taxis offer a <strong>$25 flat fare</strong> for eligible trips from PSP, airport fees included; agree the price with the driver before you leave. Farther trips down the valley are metered.</p>"
 "<h2>Uber and Lyft</h2>"
 "<p>App rides drop off at the curb in front of the terminal and <strong>pick up at a designated area at the south end of the terminal, in the commercial lane</strong>; follow the signs.</p>"
 + FIG +
 "<h2>SunLine buses</h2>"
 "<p>SunLine Transit buses stop a short walk from the terminal, at El Cielo and Kirk Douglas Way, and at Tahquitz Canyon Way and Civic Drive. Check routes and fares on SunLine's website before you fly.</p>"
 + private('Palm Springs', '/palm-springs-airport-transportation/',
   "<p>The Coachella Valley is long: Palm Desert, Indian Wells, La Quinta and Indio are 30 minutes or more away. For golf trips, wedding groups and festival weekends, a van for the whole group at a fixed price is simpler than several rideshares at surge prices.</p>") +
 faq('Palm Springs Airport transportation', [
  ('How much is a taxi from Palm Springs Airport to downtown?', 'Some taxis offer a $25 flat fare for eligible trips, including airport fees (December 2026). Confirm the price with the driver.'),
  ('Where is the Uber and Lyft pickup at PSP?', 'At the designated area at the south end of the terminal, in the commercial lane.'),
  ('Is there a bus from PSP?', 'Yes, SunLine buses stop a short walk from the terminal at El Cielo & Kirk Douglas Way and at Tahquitz Canyon Way & Civic Drive.'),
  ('How far is Palm Springs Airport from Indio?', 'About 25 miles, often 35 to 45 minutes, longer on festival weekends.'),
  ('Can I book a group van from PSP?', 'Yes, minivans and larger vans are available on our Palm Springs Airport Transportation page.'),
 ]) +
 src([('Palm Springs International Airport: Taxis, shuttles and ride sharing', 'https://flypsp.com/taxis-shuttles-ride-sharing/')])
 )))

# 10. Austin
posts.append(dict(
 id=1168, merge=[], old_att=2668,
 title='Austin Airport (AUS) to Downtown: Bus 20, Taxi and Car',
 excerpt='Getting from Austin-Bergstrom Airport (AUS) to downtown and 6th Street: CapMetro Route 20 for $1.25, where rideshares and taxis pick up, and private cars.',
 image=dict(filename='austin-airport-aus-to-downtown-austin', alt='Downtown Austin skyline over Lady Bird Lake',
  prompt='Photorealistic wide photo of the downtown Austin, Texas skyline over Lady Bird Lake at golden hour, a dark sedan on a lakeside road, no text, no logos, no visible faces.'),
 inline=dict(filename='austin-bergstrom-airport-ground-transportation', alt='Ground transportation at Austin-Bergstrom International Airport'),
 content=(
 "<p><strong>Quick answer:</strong> Austin-Bergstrom International Airport (AUS) is about 8 miles from downtown. <strong>CapMetro Route 20</strong> costs <strong>$1.25</strong>, runs every 15–30 minutes and takes about 35 minutes. Rideshares and taxis pick up under the Consolidated Rental Car Facility, reached by the Red Garage tram. A private car meets you inside and goes straight to your hotel at a fixed price per vehicle.</p>"
 + UPD +
 "<h2>AUS to downtown Austin at a glance</h2>"
 + table([
  ['CapMetro Route 20', '$1.25 (day cap $2.50)', 'Lower level, just outside baggage claim', 'Solo travelers, light bags'],
  ['Route 483 Night Owl', '$1.25', 'Same stop, after midnight to 4 am', 'Late arrivals'],
  ['Taxi', 'Metered fare', 'Rideshare and taxi pickup area', 'Walk-up rides'],
  ['Uber / Lyft', 'App price', 'Under the Consolidated Rental Car Facility', 'App users'],
  ['Private transfer', 'Fixed price per vehicle', 'Driver meets you inside', 'Families, groups, SXSW and ACL'],
 ]) +
 "<h2>CapMetro Route 20</h2>"
 "<p>Route 20 (Manor Road/Riverside) serves the airport from a stop on the lower level, just outside baggage claim. It runs <strong>every 15–30 minutes, seven days a week</strong>, costs <strong>$1.25</strong> with no surge pricing (tap a phone or card; fares cap at $2.50 a day) and takes about <strong>35 minutes</strong> to downtown. After midnight until 4 am, Route 483 Night Owl covers the same corridor.</p>"
 "<h2>Uber, Lyft and taxis</h2>"
 "<p>The rideshare pickup area is <strong>under the Consolidated Rental Car Facility</strong>, near the north side of the Red Garage. Take the Red Garage tram from either entrance on the garage's first floor, which you reach from baggage claim. Taxis from ATX Co-Op Taxi, Central City Taxi and Z-Trip use the same rideshare and taxi pickup area.</p>"
 + FIG +
 "<p>A free Mobility Assistance Zone (7 am to 2 am) serves wheelchair-accessible vehicles, taxis and rideshares.</p>"
 + private('Austin', '/austin-airport-transportation/',
   "<p>During SXSW, Austin City Limits, Formula 1 at Circuit of the Americas and UT football weekends, rideshare lines and surge prices get long. A car booked ahead with a fixed price and a driver waiting inside skips both.</p>") +
 faq('Austin Airport transportation', [
  ('Is there a bus from Austin Airport to downtown?', 'Yes. CapMetro Route 20 costs $1.25, runs every 15 to 30 minutes and takes about 35 minutes to downtown.'),
  ('Where do Uber and Lyft pick up at AUS?', 'Under the Consolidated Rental Car Facility; take the Red Garage tram from the garage’s first floor near baggage claim.'),
  ('How far is Austin Airport from 6th Street?', 'About 8 miles, usually 15 to 25 minutes by car.'),
  ('What is the best way from AUS during SXSW or ACL?', 'A private car booked ahead, so you skip the rideshare line and surge pricing.'),
  ('Can I book a ride back to AUS?', 'Yes, book a round trip or a separate airport ride on our Austin Airport Transportation page.'),
 ]) +
 src([('CapMetro: Airport service', 'https://www.capmetro.org/airport'),
      ('Austin-Bergstrom International Airport: Ground transportation', 'https://austintexas.gov/node/17671')])
 )))

os.makedirs(os.path.dirname(__file__) or '.', exist_ok=True)
for p in posts:
    assert len(p['title']) <= 60, (p['id'], len(p['title']))
    assert 120 <= len(p['excerpt']) <= 170, (p['id'], len(p['excerpt']))
    json.dump(p, open(os.path.join(os.path.dirname(__file__) or '.', '%d.json' % p['id']), 'w'), ensure_ascii=False)
json.dump([p['id'] for p in posts], open(os.path.join(os.path.dirname(__file__) or '.', 'index.json'), 'w'))
print('ok', [(p['id'], len(p['title']), len(p['excerpt']), len(p['content'].split())) for p in posts])
