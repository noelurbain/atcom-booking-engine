"""Blog batch 6 (4 Dec 2026): 8 Punta Cana resorts + 2 Miami hotel guides."""
from common import *
from extra import EXTRA, ARRIVE, season, family
P = []
PUJ = lnk('punta-cana-airport-transportation', 'Punta Cana Airport Transportation')
MIA = lnk('miami-airport-transportation', 'Miami Airport Transportation')
ARR = "<a href='/blog/arriving-at-punta-cana-airport/'>arriving at Punta Cana Airport</a>"


def resort(pid, att, name, short, area, zone, sedan, van, facts, who, nearby, tips, faqs, sources, title, excerpt, img_fn, img_alt, prompt, inl_fn):
    c = p('<strong>Quick answer:</strong> ' + short + ' From Punta Cana Airport (PUJ), a private transfer with Airport Transportation starts at <strong>USD ' + str(sedan) + '</strong> by sedan or <strong>USD ' + str(van) + '</strong> by minivan, per vehicle, one way.')
    c += upd('Punta Cana Airport Transportation')
    c += h2(name + ' at a glance') + '<table><tbody>' + ''.join('<tr><th scope="row">' + a + '</th><td>' + b + '</td></tr>' for a, b in facts) + '</tbody></table>'
    c += FIG
    x = EXTRA[pid]
    c += h2('Rooms and suites') + ul(x['rooms'])
    c += h2('Restaurants and bars') + p(x['dining'])
    c += h2('Pools, beach and things to do') + p(x['play'])
    c += h2('Who it suits') + p(who)
    c += h2('Getting there from Punta Cana Airport') + p('The resort is in the ' + area + ' area. Most flights land at Punta Cana International Airport (PUJ); see our guide to ' + ARR + ' for the e-ticket, terminals and the way out. A pre-booked driver meets you outside arrivals and takes you straight to the lobby: our price to the ' + zone + ' zone starts at USD ' + str(sedan) + ' by sedan and USD ' + str(van) + ' by minivan, per vehicle, with child seats on request. Airport taxis also wait outside; agree the fare before you leave.')
    c += ARRIVE
    c += family(sedan, van, zone)
    c += LATE
    c += h2('Nearby') + ul(nearby)
    c += h2('Tips for your stay') + ul(tips)
    c += season()
    c += h2('Going back to the airport') + p('Book the ride back when you book the arrival. Leave the resort about 3 hours before an international flight, which includes the drive and check-in at PUJ.')
    c += p('See prices and book on our ' + PUJ + ' page.' + PER)
    c += faq(name, faqs + x['faqs'])
    c += src(sources + x['src'])
    P.append(dict(id=pid, old_att=att, title=title, excerpt=excerpt, image=img(img_fn, img_alt, prompt), inline=img(inl_fn, name), content=c))


resort(1545, None, 'Royalton Punta Cana', 'Royalton Punta Cana Resort & Casino is a family and couples all-inclusive on Playa Arena Gorda in Bávaro, about 25 minutes from the airport, with 317 rooms, a casino and a kids club for ages 4 to 12.',
       'Bávaro (Arena Gorda)', 'Arena Gorda', 35, 40,
       [['Where', 'Playa Arena Gorda, Bávaro'], ['From PUJ', 'About 25 minutes'], ['Rooms', '317'], ['Good for', 'Families and couples'], ['Kids', 'Children\'s club, ages 4–12'], ['Extras', 'Casino; Diamond Club with lounge, butler and beach area']],
       'Families who want a kids club and a lively resort, and couples who like having a casino and the Diamond Club upgrade with its own lounge and beach area.',
       ['Other resorts along Arena Gorda and the Bávaro beach walk', 'Golf courses in the Bávaro area', 'Excursions to Saona Island and Santo Domingo leave from Bávaro hotels'],
       ['The Diamond Club is a paid upgrade; check what your booking includes.', 'Bring reef-safe sunscreen for snorkelling trips.', 'Ask for child seats when you book the transfer if you travel with small children.'],
       [('How far is Royalton Punta Cana from the airport?', 'About 25 minutes by car.'), ('Is Royalton Punta Cana good for families?', 'Yes, it has a children\'s club for ages 4 to 12.'), ('Does Royalton Punta Cana have a casino?', 'Yes, the resort has a casino.'), ('How much is a private transfer from PUJ to Royalton Punta Cana?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('What is the Diamond Club?', 'Royalton\'s premium tier, with lounge access, butler service and a dedicated beach area.')],
       [('Costco Travel: Royalton Punta Cana (location, rooms, airport distance)', 'https://www.costcotravel.com/hotels/Caribbean/puertoRico/PuntaCanaRoyaltonPuntaCana')],
       'Royalton Punta Cana Resort & Casino: Guide and Transfers', 'Royalton Punta Cana on Playa Arena Gorda: 317 rooms, kids club, casino and Diamond Club, 25 minutes from PUJ, with private transfers from USD 35.',
       'royalton-punta-cana-resort-guide', 'Beachfront resort pool in Bávaro, Punta Cana', 'Photorealistic wide photo of a large all-inclusive resort pool with palm trees next to a white-sand Caribbean beach in Punta Cana, sunny day, no text, no logos, no visible faces.', 'royalton-punta-cana-arena-gorda')

resort(1546, None, 'Majestic Mirage Punta Cana', 'Majestic Mirage Punta Cana sits right on Playa Arena Gorda, about 25 km from the airport, with 510 rooms split between adults-only Mirage Club buildings and two Family Club buildings.',
       'Bávaro (Arena Gorda)', 'Arena Gorda', 35, 40,
       [['Where', 'On the beach at Playa Arena Gorda'], ['From PUJ', 'About 25 km'], ['Rooms', '510'], ['Good for', 'Adults (Mirage Club, 18+) and families (Family Club)'], ['Kids', 'Splash kids club and a teens\' games area'], ['Extras', '12 pools, 8 restaurants, 14 bars; butler service in the club sections']],
       'Couples who want an adults-only building within a big resort, and families who prefer the Family Club with its kids club and teens\' area. Golfers have Punta Blanca Golf Club about 3.6 km away.',
       ['Punta Blanca Golf Club, about 3.6 km', 'Other Arena Gorda resorts along the beach', 'Bávaro shops and restaurants, a short taxi ride'],
       ['Check whether your room is in the Mirage Club (18+) or the Family Club when you book.', 'With 12 pools, ask at check-in which ones are quietest.', 'Add child seats to your transfer for small children.'],
       [('How far is Majestic Mirage from Punta Cana Airport?', 'About 25 km.'), ('Is Majestic Mirage adults-only?', 'Partly: five Mirage Club buildings are for guests 18+, and two Family Club buildings take all ages.'), ('How many rooms does Majestic Mirage have?', '510.'), ('How much is a private transfer from PUJ to Majestic Mirage?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Is there golf near Majestic Mirage?', 'Yes, Punta Blanca Golf Club is about 3.6 km away.')],
       [('Air Canada Vacations: Majestic Mirage Punta Cana', 'https://vacations.aircanada.com/en/accommodation-details/PUJMMP/majestic-mirage-punta-cana')],
       'Majestic Mirage Punta Cana: Resort Guide and PUJ Transfers', 'Majestic Mirage Punta Cana on Arena Gorda: 510 rooms, adults-only Mirage Club and Family Club, 12 pools, and private transfers from PUJ from USD 35.',
       'majestic-mirage-punta-cana-guide', 'Resort pools and palm trees on Arena Gorda beach', 'Photorealistic wide photo of several turquoise resort pools with palm trees leading to a Caribbean beach, late afternoon light, no text, no logos, no visible faces.', 'majestic-mirage-punta-cana-arena-gorda')

resort(1547, None, 'Tortuga Bay', 'Tortuga Bay is the small luxury hotel inside Puntacana Resort & Club, with 13 villas and 30 suites designed by Oscar de la Renta, a golf cart for every unit and access to the big resort\'s beach, pools and marina. Puntacana Resort is close to the airport.',
       'Puntacana Resort & Club', 'Punta Cana Village & Puntacana Resort', 35, 40,
       [['Where', 'Inside Puntacana Resort & Club'], ['From PUJ', 'A short drive; the resort is next to the airport area'], ['Units', '13 villas and 30 suites'], ['Design', 'Oscar de la Renta'], ['Getting around', 'A golf cart with every unit'], ['Extras', 'Golf, marina, diving, sailing; kids program at the main resort']],
       'Couples and families who want a quiet, private stay with villa space, golf and the services of a large resort around them.',
       ['Golf courses of Puntacana Resort & Club', 'The marina for sailing and diving trips', 'Punta Cana Village for shops and restaurants'],
       ['Use your golf cart to reach the beach, restaurants and golf inside the resort.', 'Book tee times early in high season.', 'Tell us the villa or suite name so the driver goes to the right gate.'],
       [('How many rooms does Tortuga Bay have?', '13 villas and 30 suites.'), ('Who designed Tortuga Bay?', 'Oscar de la Renta designed the villas.'), ('Is Tortuga Bay close to Punta Cana Airport?', 'Yes, it is inside Puntacana Resort & Club, a short drive from the airport.'), ('How much is a private transfer from PUJ to Tortuga Bay?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Can Tortuga Bay guests use the rest of Puntacana Resort?', 'Yes, its pools, beach, restaurants, marina and activities.')],
       [('Michelin Guide: Tortuga Bay, Puntacana Resort & Club', 'https://guide.michelin.com/ie/en/hotels-stays/punta-cana/tortuga-bay-puntacana-resort-club-7609')],
       'Tortuga Bay at Puntacana Resort & Club: Guide and Transfers', 'Tortuga Bay at Puntacana Resort & Club: 13 villas and 30 suites by Oscar de la Renta, golf carts, golf and marina, with transfers from PUJ from USD 35.',
       'tortuga-bay-puntacana-resort-guide', 'Luxury villa terrace facing the sea in Punta Cana', 'Photorealistic wide photo of a white luxury villa terrace with a small private pool facing a calm turquoise sea, palm trees, a golf cart parked nearby, no text, no logos, no visible faces.', 'tortuga-bay-puntacana-villa')

resort(1548, None, 'Eden Roc Cap Cana', 'Eden Roc Cap Cana is a small luxury resort of stand-alone suites inside the gated Cap Cana community, about a 10-minute drive from Punta Cana Airport, with a golf cart for guests and a Jack Nicklaus golf course nearby. The Michelin Guide gives it Two Keys.',
       'Cap Cana', 'Cap Cana', 35, 40,
       [['Where', 'Cap Cana, a gated beachfront community'], ['From PUJ', 'About 10 minutes'], ['Rooms', 'Stand-alone suites and villas'], ['Getting around', 'Golf cart for guests'], ['Kids', 'Kids club with play area, games and mini spa'], ['Recognition', 'Michelin Two Keys']],
       'Couples and families looking for privacy and space, with golf next door and a short ride from the airport.',
       ['Punta Espada, the Jack Nicklaus course in Cap Cana', 'Juanillo Beach', 'Cap Cana marina'],
       ['Some room rates include round-trip transfers; check yours before booking a car.', 'Book golf and restaurant tables ahead in high season.', 'Give the driver your villa or suite name for the gate.'],
       [('How far is Eden Roc Cap Cana from the airport?', 'About a 10-minute drive from Punta Cana Airport.'), ('Is Eden Roc Cap Cana good for families?', 'Yes, it has a kids club with a play area, games and a mini spa.'), ('Is there golf near Eden Roc Cap Cana?', 'Yes, a Jack Nicklaus course is nearby in Cap Cana.'), ('How much is a private transfer from PUJ to Eden Roc?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Does Eden Roc include airport transfers?', 'Some rates include them; check your booking.')],
       [('Michelin Guide: Eden Roc Cap Cana', 'https://guide.michelin.com/mx/es/hotels-stays/punta-cana/eden-roc-cap-cana-6730')],
       'Eden Roc Cap Cana: Luxury Suites, Golf and Airport Transfers', 'Eden Roc Cap Cana: stand-alone suites in gated Cap Cana, 10 minutes from PUJ, golf carts and a Jack Nicklaus course nearby; transfers from USD 35.',
       'eden-roc-cap-cana-guide', 'Luxury suite pool at Cap Cana', 'Photorealistic wide photo of an elegant white boutique resort with a long infinity pool, palm trees and a calm sea beyond, soft morning light, no text, no logos, no visible faces.', 'eden-roc-cap-cana-suites')

resort(1549, None, 'Hyatt Zilara Cap Cana', 'Hyatt Zilara Cap Cana is an adults-only all-inclusive on Juanillo Beach in Cap Cana, about 13 km from Punta Cana Airport, with 375 rooms and access to some restaurants at its family-friendly sister, Hyatt Ziva Cap Cana.',
       'Cap Cana (Juanillo Beach)', 'Cap Cana', 35, 40,
       [['Where', 'Juanillo Beach, Cap Cana'], ['From PUJ', 'About 13 km'], ['Rooms', '375, mostly junior suites'], ['Good for', 'Adults only'], ['Shared', 'Some restaurants at Hyatt Ziva Cap Cana next door'], ['Extras', 'Infinity pool, six bars, spa, nightly entertainment']],
       'Couples and friends who want an adults-only resort on one of the area\'s best beaches, close to the airport.',
       ['Juanillo Beach', 'Hyatt Ziva Cap Cana next door (family resort)', 'Punta Espada golf and the Cap Cana marina'],
       ['Check the minimum age on your booking.', 'Some dinners are at Hyatt Ziva next door; book them early.', 'Families travelling with you can stay at Hyatt Ziva, the family sister resort.'],
       [('Is Hyatt Zilara Cap Cana adults-only?', 'Yes.'), ('How far is Hyatt Zilara Cap Cana from the airport?', 'About 13 km from Punta Cana International Airport.'), ('Which beach is Hyatt Zilara Cap Cana on?', 'Juanillo Beach.'), ('How much is a private transfer from PUJ to Hyatt Zilara Cap Cana?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Can Zilara guests use Hyatt Ziva Cap Cana?', 'Some restaurants are located at Hyatt Ziva and are open to Zilara guests.')],
       [('Air Canada Vacations: Hyatt Zilara Cap Cana', 'https://vacations.aircanada.com/en/accommodation-details/PUJHZC/hyatt-zilara-cap-cana')],
       'Hyatt Zilara Cap Cana: Adults-Only Guide and PUJ Transfers', 'Hyatt Zilara Cap Cana: adults-only on Juanillo Beach, 375 rooms, 13 km from PUJ, shared dining with Hyatt Ziva, and private transfers from USD 35.',
       'hyatt-zilara-cap-cana-guide', 'Juanillo Beach in Cap Cana', 'Photorealistic wide photo of a long white-sand beach with turquoise water and palm trees in Cap Cana, a few empty sun loungers, bright day, no text, no logos, no visible faces.', 'hyatt-zilara-juanillo-beach')

resort(1534, None, 'Sanctuary Cap Cana', 'Sanctuary Cap Cana is an adults-only all-inclusive (18+) with 324 suites on a white-sand beach in gated Cap Cana, about 14 km and 15 minutes from Punta Cana Airport, with access to Punta Espada Golf Club.',
       'Cap Cana', 'Cap Cana', 35, 40,
       [['Where', 'Beachfront in Cap Cana'], ['From PUJ', 'About 14 km, 15 minutes'], ['Rooms', '324 suites'], ['Good for', 'Adults only (18+)'], ['Dining', 'Five restaurants, seven bars'], ['Extras', 'Spa, fitness centre, Punta Espada Golf Club access']],
       'Couples, honeymooners and adult friends who want a quiet beach resort close to the airport, with top golf nearby.',
       ['Punta Espada Golf Club', 'Juanillo Beach and the Cap Cana marina', 'Scape Park and Hoyo Azul'],
       ['Book spa treatments early in high season.', 'Golfers: ask the resort about Punta Espada tee times.', 'Pack a light jacket for air-conditioned restaurants.'],
       [('Is Sanctuary Cap Cana adults-only?', 'Yes, the minimum check-in age is 18.'), ('How far is Sanctuary Cap Cana from the airport?', 'About 14 km, roughly a 15-minute drive.'), ('How many suites does Sanctuary Cap Cana have?', '324.'), ('How much is a private transfer from PUJ to Sanctuary Cap Cana?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Is there golf at Sanctuary Cap Cana?', 'Guests have access to Punta Espada Golf Club.')],
       [('Marriott: Sanctuary Cap Cana', 'https://www.marriott.com/en-us/hotels/pujlc/overview/')],
       'Sanctuary Cap Cana: Adults-Only Resort Guide and Transfers', 'Sanctuary Cap Cana: adults-only (18+) with 324 suites on a Cap Cana beach, 15 minutes from PUJ, Punta Espada golf, and transfers from USD 35.',
       'sanctuary-cap-cana-resort-guide', 'Beachfront resort in Cap Cana at sunset', 'Photorealistic wide photo of a Mediterranean-style beachfront resort with white buildings and palm trees on a Caribbean beach at sunset, no text, no logos, no visible faces.', 'sanctuary-cap-cana-beach')

resort(1533, None, 'Grand Palladium Punta Cana', 'Grand Palladium Punta Cana Resort & Spa is a large family all-inclusive on Bávaro Beach, about 20 km from Punta Cana Airport, with 582 rooms, baby, kids and teens clubs, and access to its sister resort, Grand Palladium Palace.',
       'Bávaro', 'Bávaro', 35, 40,
       [['Where', 'Bávaro Beach'], ['From PUJ', 'About 20 km'], ['Rooms', '582'], ['Good for', 'Families'], ['Kids', 'Baby club (1–3), kids club (4–12), teens club (13–17), splash park'], ['Shared', '"Stay at one, play at more" with Grand Palladium Palace']],
       'Families with children of any age: the clubs cover babies to teenagers, and the sister resort doubles the choice of restaurants and pools.',
       ['Grand Palladium Palace, next door', 'El Cortecito and Los Corales, along the beach', 'Bávaro shops and excursions'],
       ['Book the baby or kids club on the first day in busy weeks.', 'Ask for a minivan and child seats for families with luggage.', 'The complex is large; ask for a map at check-in.'],
       [('How far is Grand Palladium Punta Cana from the airport?', 'About 20 km.'), ('Is Grand Palladium Punta Cana good for kids?', 'Yes, it has baby, kids and teens clubs and a splash park.'), ('How many rooms does Grand Palladium Punta Cana have?', '582.'), ('How much is a private transfer from PUJ to Grand Palladium Punta Cana?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Can I use the other Palladium hotels?', 'Yes, guests can use services at Grand Palladium Palace under "Stay at one, play at more".')],
       [('Air Canada Vacations: Grand Palladium Punta Cana Resort & Spa', 'https://vacations.aircanada.com/en/accommodation-details/HID-829923/grand-palladium-punta-cana-resort--spa')],
       'Grand Palladium Punta Cana: Family Guide and Transfers', 'Grand Palladium Punta Cana on Bávaro Beach: 582 rooms, baby, kids and teens clubs, shared Palace facilities, and transfers from PUJ from USD 35.',
       'grand-palladium-punta-cana-guide', 'Family resort on Bávaro Beach', 'Photorealistic wide photo of a family resort with a colorful splash park and pool by palm trees near a Caribbean beach, sunny, no text, no logos, no visible faces.', 'grand-palladium-bavaro-beach')

resort(1537, None, 'whala!bávaro', 'whala!bávaro is a mid-priced all-inclusive in Bávaro\'s entertainment district, a minute\'s walk from Los Corales Beach and about 28 minutes by car from Punta Cana Airport, with 212 rooms, three pools and a spa.',
       'Bávaro (Los Corales)', 'Bávaro', 35, 40,
       [['Where', 'Bávaro entertainment district, near Los Corales Beach'], ['From PUJ', 'About 28 minutes'], ['Rooms', '212'], ['Good for', 'Budget travelers, couples and families'], ['Pools', 'Three outdoor pools'], ['Extras', 'Spa, 24-hour gym, golf course next door']],
       'Travelers on a budget who want an all-inclusive near the beach bars, shops and restaurants of Los Corales and El Cortecito.',
       ['Los Corales Beach, a minute\'s walk', 'Bars and restaurants of Los Corales and El Cortecito', 'An 18-hole golf course next door'],
       ['The hotel is a short walk from the beach rather than on it.', 'Evenings out in Los Corales are easy on foot.', 'Book a minivan if you travel with lots of luggage.'],
       [('Is whala!bávaro on the beach?', 'It is about a minute\'s walk from Los Corales Beach.'), ('How far is whala!bávaro from the airport?', 'About 28 minutes by car.'), ('How many rooms does whala!bávaro have?', '212.'), ('How much is a private transfer from PUJ to whala!bávaro?', 'USD 35 by sedan or USD 40 by minivan with Airport Transportation, one way (December 2026).'), ('Is whala!bávaro all-inclusive?', 'Yes.')],
       [('Expedia: whala!bávaro (location, rooms, facilities)', 'https://www.expedia.com/Punta-Cana-Hotels-Whalabavaro-All-Inclusive.h1550498.Hotel-Information')],
       'whala!bávaro Punta Cana: Hotel Guide and Airport Transfers', 'whala!bávaro in Bávaro: 212 rooms a minute from Los Corales Beach, 28 minutes from PUJ, three pools and a spa, with private transfers from USD 35.',
       'whala-bavaro-punta-cana-guide', 'Los Corales beach in Bávaro', 'Photorealistic wide photo of a lively Caribbean beach with palm trees, beach bars and turquoise water in Bávaro, afternoon light, no text, no logos, no visible faces.', 'whala-bavaro-los-corales')

# ---------- Miami 1498 hotels near MIA ----------
c = p('<strong>Quick answer:</strong> the closest hotel to Miami International Airport (MIA) is the <strong>Miami International Airport Hotel</strong>, inside the terminal at Concourse E. Many more hotels sit within a few minutes of the airport around Blue Lagoon, LeJeune Road and Doral, most with a free shuttle. For a night before an early flight or after a late landing they save time; for a holiday, Miami Beach, Brickell or Coral Gables are better bases. A private transfer from MIA starts at <strong>USD 88</strong> to Doral or Coral Gables.')
c += upd('Miami Airport Transportation')
c += h2('Where to stay near MIA') + tbl(['Area', 'Distance', 'Best for', 'Getting there'], [
    ['Inside the airport (Concourse E)', '0 min', 'Very early flights, short layovers', 'Walk'],
    ['Blue Lagoon and LeJeune Road', 'A few minutes', 'One night before or after a flight', 'Hotel shuttle or taxi'],
    ['Doral', 'About 15 minutes', 'Business trips, golf, outlet shopping', 'Private transfer from USD 88'],
    ['Coral Gables', 'About 15–20 minutes', 'A quieter base with restaurants', 'Private transfer from USD 88']])
c += FIG
c += h2('Tips') + ul([
    '<strong>Shuttles:</strong> many airport hotels run free shuttles from the arrivals curb; check the pickup point and hours before you land.',
    '<strong>Early flights:</strong> an airport hotel lets you check in at the terminal within minutes; for a 6 am flight it can save a very early drive across Miami.',
    '<strong>Cruise passengers:</strong> PortMiami is about 20–30 minutes from the airport; our transfer to the cruise terminals starts at USD 94.',
    '<strong>Rental cars:</strong> the MIA Mover train links the terminal to the Rental Car Center and the Miami Intermodal Center.'])
c += h2('Who should stay near the airport') + ul([
    '<strong>Early departures:</strong> with a flight before 8 am, staying a few minutes from the terminal avoids a pre-dawn drive across the causeways.',
    '<strong>Late arrivals:</strong> landing near midnight, it can be easier to sleep close by and head to the beach in the morning.',
    '<strong>Short layovers and missed connections:</strong> the in-terminal hotel means no shuttle and no traffic.',
    '<strong>Cruise passengers:</strong> fly in the day before, sleep near the airport or downtown, and reach PortMiami in the morning without stress.',
    '<strong>Business travelers:</strong> many offices are in Doral and around the airport.'])
c += h2('What to choose between') + p('The <strong>in-terminal hotel</strong> wins on convenience: you walk from your room to check-in. Hotels around <strong>Blue Lagoon</strong> and <strong>LeJeune Road</strong> are a short shuttle ride away and often cheaper, with free shuttles on a loop. <strong>Doral</strong>, west of the airport, has larger business hotels, golf resorts and big shopping malls, about 15 minutes away. <strong>Coral Gables</strong>, to the south, has a walkable centre with restaurants on Miracle Mile and is a calm base for a first night.')
c += h2('Arriving at Miami Airport, step by step') + ol([
    'Clear immigration and customs (international flights) and collect your bags on the arrivals level.',
    '<strong>Private transfer:</strong> your driver meets you at the meeting point in your confirmation, with a sign showing your name, and has tracked your flight.',
    '<strong>Taxi:</strong> follow the signs to the taxi rank outside arrivals.',
    '<strong>Ride apps:</strong> follow the signs to the rideshare pickup area.',
    '<strong>Rental cars and Metrorail:</strong> take the free MIA Mover train from the terminal to the Miami Intermodal Center, home of the Rental Car Center and the Metrorail Orange Line.'])
c += h2('Late arrivals, children and accessibility') + ul([
    '<strong>Late flights:</strong> hotel shuttles stop at night at some hotels; check the last run, or book a car that waits for you.',
    '<strong>Child seats:</strong> taxis and ride apps rarely carry them; add them to a private transfer when you book.',
    '<strong>Wheelchairs:</strong> tell us when you book so the right vehicle is sent; ask your hotel for an accessible room and shuttle.'])
c += h2('Best time to visit Miami') + p('November to April is the dry season, with warm days, low humidity and the highest hotel prices, especially at Christmas, New Year, spring break and during Art Basel in early December. May to October is hot and humid, with afternoon thunderstorms most days. The Atlantic hurricane season runs from 1 June to 30 November, peaking in August to October.')
c += h2('Going into the city instead') + p('If you have more than a night, consider staying where you will spend your time. Our private transfers from MIA: Downtown and Brickell from USD 94, Miami Beach from USD 107, Key Biscayne from USD 125, Bal Harbour and Sunny Isles from USD 125, Fort Lauderdale from USD 150, per vehicle.')
c += p('See prices and book on our ' + MIA + ' page.' + PER)
c += faq('hotels near Miami Airport', [
    ('Is there a hotel inside Miami International Airport?', 'Yes, the Miami International Airport Hotel is inside the terminal at Concourse E.'),
    ('Do hotels near MIA have free shuttles?', 'Many do; check the pickup point and hours with your hotel.'),
    ('How far is Doral from Miami Airport?', 'About 15 minutes by car.'),
    ('How much is a private transfer from MIA to Miami Beach?', 'From USD 107 per sedan with Airport Transportation (December 2026).'),
    ('How do I get from MIA to the rental cars?', 'Take the MIA Mover train to the Rental Car Center.'),
    ('How far is PortMiami from Miami Airport?', 'About 20–30 minutes by car; our transfer to the cruise terminals starts at USD 94 per sedan.'),
    ('Do airport hotel shuttles run all night?', 'Not always; check the last shuttle time with your hotel before a late flight.'),
    ('Is Coral Gables a good place to stay near the airport?', 'Yes, it is about 15–20 minutes away, with restaurants and a calmer feel; our transfer starts at USD 88.')])
c += src([('Travel Weekly: Miami International Airport Hotel (Concourse E)', 'https://www.travelweekly.com/Hotels/Miami/Miami-International-Airport-Hotel-p3794996')])
P.append(dict(id=1498, old_att=None, title='Hotels Near Miami Airport (MIA): Where to Stay and How', excerpt='Hotels near Miami International Airport: the in-terminal hotel at Concourse E, Blue Lagoon and Doral, free shuttles, and private transfers from USD 88.',
    image=img('hotels-near-miami-airport', 'Hotel near Miami airport at dusk', 'Photorealistic wide photo of a modern hotel building with palm trees at dusk near an airport, a plane in the evening sky, no text, no logos, no visible faces.'),
    inline=img('miami-airport-hotel-area', 'Hotels near Miami Airport'), content=c))

# ---------- Miami 1496 first-time accommodation ----------
c = p('<strong>Quick answer:</strong> first-time visitors to Miami usually stay in <strong>South Beach</strong> for the beach and nightlife, <strong>Brickell and Downtown</strong> for restaurants and business, <strong>Wynwood and Edgewater</strong> for art and a younger feel, or <strong>Coral Gables and Coconut Grove</strong> for quiet, leafy streets. All are 15–30 minutes from Miami International Airport (MIA). A private transfer with Airport Transportation starts at <strong>USD 88</strong>, per vehicle.')
c += upd('Miami Airport Transportation')
c += h2('Miami neighborhoods at a glance') + tbl(['Area', 'Best for', 'Private transfer from MIA (sedan)'], [
    ['Miami Beach (South Beach)', 'Beach, Art Deco, nightlife', 'From USD 107'],
    ['Downtown and Brickell', 'Restaurants, business, cruise port', 'From USD 94'],
    ['Wynwood, Edgewater and Design District', 'Street art, galleries, cafés', 'From USD 94'],
    ['Coral Gables and Coconut Grove', 'Quiet, families, the university area', 'From USD 88'],
    ['Key Biscayne', 'Calm beaches, nature', 'From USD 125'],
    ['Bal Harbour, Sunny Isles and Aventura', 'Upscale beaches and shopping', 'From USD 125']])
c += FIG
c += h2('The neighborhoods in more detail') + p('<strong>South Beach</strong> is the classic first visit: Ocean Drive\'s Art Deco hotels, the wide beach at Lummus Park, Lincoln Road for shopping and a busy nightlife. Mid-Beach and North Beach, further up the island, are quieter with larger resorts.') + p('<strong>Brickell and Downtown</strong> are the high-rise heart of the city: rooftop bars, restaurants, Bayfront Park and the museums at Museum Park, with the free Metromover linking the area and PortMiami a short ride away.') + p('<strong>Wynwood, Edgewater and the Design District</strong> are known for street art, galleries, breweries and designer shops; they suit travelers who care more about food and culture than the beach.') + p('<strong>Coral Gables and Coconut Grove</strong>, south of downtown, are green and residential, with Mediterranean-style streets, the Venetian Pool, bayside parks and good restaurants, and are the closest of these areas to the airport.') + p('<strong>Key Biscayne</strong> is an island of calm beaches and state parks across the Rickenbacker Causeway. <strong>Bal Harbour, Sunny Isles and Aventura</strong>, in the north, offer high-rise beach hotels, the Bal Harbour Shops and Aventura Mall.')
c += h2('How to choose') + ul([
    '<strong>Beach holiday:</strong> Miami Beach, or Sunny Isles for a calmer stretch of sand.',
    '<strong>City break and food:</strong> Brickell and Downtown.',
    '<strong>Art and culture:</strong> Wynwood and the Design District.',
    '<strong>Families:</strong> Coral Gables or Key Biscayne.',
    '<strong>Before a cruise:</strong> Downtown, close to PortMiami.'])
c += h2('Getting from the airport') + p('From MIA you can take a taxi, a ride app, Metrorail\'s Orange Line from the Miami Intermodal Center (reached by the MIA Mover train), or a pre-booked private transfer. With luggage and a family, a private car that waits for you is the simplest: our sedans start at USD 88 to Coral Gables and Doral, USD 94 to Downtown, Brickell and Wynwood, and USD 107 to Miami Beach; minivans start at USD 182.')
c += h2('Arriving at Miami Airport, step by step') + ol([
    'Clear immigration and customs (international flights) and collect your bags on the arrivals level.',
    '<strong>Private transfer:</strong> your driver meets you at the meeting point in your confirmation, with a sign showing your name, and has tracked your flight.',
    '<strong>Taxi:</strong> follow the signs to the taxi rank outside arrivals.',
    '<strong>Ride apps:</strong> follow the signs to the rideshare pickup area.',
    '<strong>Rental cars and Metrorail:</strong> take the free MIA Mover train from the terminal to the Miami Intermodal Center, home of the Rental Car Center and the Metrorail Orange Line.'])
c += h2('What the airport ride costs for a family of four') + p('A family with four suitcases needs a minivan: from USD 182 to Coral Gables and USD 188 to Downtown, Brickell or Wynwood, and USD 219 to Miami Beach, per vehicle, one way. A couple with two cases fits in a sedan from USD 88. The price is fixed when you book, child seats can be added, and the driver waits if your flight is late.')
c += h2('Best time to visit Miami') + p('November to April is the dry season, with warm days, low humidity and the highest hotel prices, especially at Christmas, New Year, spring break and during Art Basel in early December. May to October is hot and humid, with afternoon thunderstorms most days. The Atlantic hurricane season runs from 1 June to 30 November, peaking in August to October.')
c += h2('Tips for first-timers') + ul([
    'Hotel parking in Miami Beach and Brickell is expensive; you may not need a car.',
    'Traffic on the causeways to Miami Beach is heavy at rush hour; plan airport runs with extra time.',
    'Art Basel week in early December fills hotels across the city; book early.'])
c += p('See prices and book on our ' + MIA + ' page.' + PER)
c += faq('where to stay in Miami', [
    ('Where should first-timers stay in Miami?', 'South Beach for the beach and nightlife, or Brickell and Downtown for food and city life.'),
    ('How far is South Beach from Miami Airport?', 'About 20–30 minutes by car, longer at rush hour.'),
    ('Which Miami area is best for families?', 'Coral Gables or Key Biscayne.'),
    ('How much is a private transfer from MIA to Miami Beach?', 'From USD 107 per sedan with Airport Transportation (December 2026).'),
    ('Do I need a car in Miami?', 'Not if you stay in Miami Beach, Brickell or Downtown; parking there is expensive.'),
    ('Where should I stay before a cruise from Miami?', 'Downtown or Brickell, a short ride from PortMiami.'),
    ('When is the best time to visit Miami?', 'November to April, the dry season; book early for Christmas, spring break and Art Basel week.'),
    ('How much is a minivan from Miami Airport to Miami Beach?', 'From USD 219 per vehicle with Airport Transportation (December 2026).')])
P.append(dict(id=1496, old_att=None, title='Where to Stay in Miami for First-Timers, and Getting There', excerpt='Where to stay in Miami for the first time: South Beach, Brickell, Wynwood, Coral Gables or Key Biscayne, and private transfers from MIA from USD 88.',
    image=img('where-to-stay-in-miami-first-time', 'Miami Beach Art Deco street at sunset', 'Photorealistic wide photo of a Miami Beach street with pastel Art Deco hotels and palm trees at sunset, a few parked cars, no text, no logos, no visible faces.'),
    inline=img('miami-neighborhoods-guide', 'Miami neighborhoods'), content=c))
