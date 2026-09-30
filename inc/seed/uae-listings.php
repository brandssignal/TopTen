<?php
/**
 * Starter listings: well-known UAE businesses, 10 per category.
 *
 * Each item: name, location (shown on the listing), geo (what the map lookup searches for),
 * description. Ratings and reviews are not included: every listing starts with no reviews.
 * Photos are free-licence Unsplash stock images that fit the category, not the business's own.
 */

if (!defined('ABSPATH')) {
    exit;
}

return [
    'Hotels' => [
        'photos' => [
            'photo-1566073771259-6a8506099945', 'photo-1542314831-068cd1dbfeeb', 'photo-1582719478250-c89cae4dc85b',
            'photo-1571003123894-1f0594d2b5d9', 'photo-1520250497591-112f2f40a3f4',
        ],
        'items'  => [
            ['Burj Al Arab Jumeirah', 'Jumeirah Beach Road, Umm Suqeim 3, Dubai', 'Burj Al Arab, Dubai', 'Sail-shaped all-suite hotel on its own island off Jumeirah Beach, with private beach, several restaurants and butler service.'],
            ['Atlantis The Palm', 'Crescent Road, Palm Jumeirah, Dubai', 'Atlantis The Palm, Dubai', 'Landmark resort at the tip of Palm Jumeirah with Aquaventure Waterpark, The Lost Chambers Aquarium and celebrity-chef restaurants.'],
            ['Armani Hotel Dubai', 'Burj Khalifa, Downtown Dubai, Dubai', 'Armani Hotel Dubai, Burj Khalifa', 'Hotel designed by Giorgio Armani inside Burj Khalifa, steps from The Dubai Mall and the Dubai Fountain.'],
            ['Emirates Palace Mandarin Oriental', 'West Corniche Road, Al Ras Al Akhdar, Abu Dhabi', 'Emirates Palace, Abu Dhabi', 'Palatial beachfront hotel on Abu Dhabi\'s Corniche with gold-accented interiors, a long private beach and landscaped gardens.'],
            ['Jumeirah Al Qasr', 'Madinat Jumeirah, Umm Suqeim 3, Dubai', 'Jumeirah Al Qasr, Madinat Jumeirah, Dubai', 'Arabian summer-palace style hotel in Madinat Jumeirah, linked by waterways (abras) to the souk and restaurants.'],
            ['One&Only Royal Mirage', 'King Salman Bin Abdulaziz Al Saud Street, Al Sufouh, Dubai', 'One&Only Royal Mirage, Dubai', 'Moorish-style beach resort set in gardens along a private beach, with an Oriental hammam and several restaurants.'],
            ['Four Seasons Resort Dubai at Jumeirah Beach', 'Jumeirah Beach Road, Jumeirah 2, Dubai', 'Four Seasons Resort Dubai at Jumeirah Beach', 'Beachfront resort on Jumeirah Beach Road with pools, a private beach and views of the Dubai skyline.'],
            ['Address Downtown', 'Sheikh Mohammed bin Rashid Boulevard, Downtown Dubai, Dubai', 'Address Downtown, Dubai', 'High-rise hotel next to The Dubai Mall with views of Burj Khalifa and the Dubai Fountain.'],
            ['Qasr Al Sarab Desert Resort by Anantara', 'Qasr Al Sarab Road, Liwa Desert, Abu Dhabi', 'Qasr Al Sarab Desert Resort by Anantara', 'Remote desert resort among the dunes of the Empty Quarter, with pool villas, dune activities and a spa.'],
            ['Waldorf Astoria Ras Al Khaimah', 'Vienna Street, Al Hamra, Ras Al Khaimah', 'Waldorf Astoria Ras Al Khaimah', 'Palace-style beach resort in Ras Al Khaimah with a private beach, golf nearby and a range of restaurants.'],
        ],
    ],

    'Restaurants' => [
        'photos' => [
            'photo-1517248135467-4c7edcad34c4', 'photo-1414235077428-338989a2e8c0', 'photo-1555396273-367ea4eb4db5',
            'photo-1552566626-52f8b828add9', 'photo-1504674900247-0877df9cc836',
        ],
        'items'  => [
            ['Al Hadheerah', 'Bab Al Shams Desert Resort, Al Marmoom, Dubai', 'Bab Al Shams Desert Resort, Dubai', 'Open-air desert restaurant at Bab Al Shams with an Arabic buffet, live cooking stations and traditional entertainment. Open in the cooler months.'],
            ['Pierchic', 'Jumeirah Al Qasr, Madinat Jumeirah, Dubai', 'Pierchic, Madinat Jumeirah, Dubai', 'Seafood restaurant at the end of a wooden pier over the sea, facing Burj Al Arab.'],
            ['Zuma Dubai', 'Gate Village 06, DIFC, Dubai', 'Zuma, Gate Village, DIFC, Dubai', 'Contemporary Japanese izakaya-style restaurant and lounge in the Dubai International Financial Centre.'],
            ['Al Mallah', '2nd of December Street, Al Satwa, Dubai', 'Al Mallah, 2nd of December Street, Dubai', 'Long-running Lebanese spot on 2nd of December Street, known for shawarma, falafel and fresh juices.'],
            ['Ravi Restaurant', 'Al Satwa Road, Al Satwa, Dubai', 'Ravi Restaurant, Satwa, Dubai', 'Casual Pakistani restaurant in Satwa serving curries, grills and breads since the 1970s.'],
            ['Nobu Dubai', 'Atlantis The Palm, Palm Jumeirah, Dubai', 'Nobu, Atlantis The Palm, Dubai', 'Chef Nobu Matsuhisa\'s Japanese-Peruvian restaurant at Atlantis The Palm.'],
            ['Al Fanar Restaurant & Cafe', 'Al Seef, Bur Dubai, Dubai', 'Al Fanar Restaurant, Al Seef, Dubai', 'Emirati restaurant on the Dubai Creek at Al Seef, serving traditional dishes in a heritage-style setting.'],
            ['Li Beirut', 'Conrad Abu Dhabi Etihad Towers, Corniche Road West, Abu Dhabi', 'Conrad Abu Dhabi Etihad Towers', 'Lebanese restaurant with a sea-view terrace at Conrad Abu Dhabi Etihad Towers, listed in the MICHELIN Guide.'],
            ['Hakkasan Abu Dhabi', 'Emirates Palace, West Corniche Road, Abu Dhabi', 'Emirates Palace, Abu Dhabi', 'Modern Cantonese restaurant inside Emirates Palace Mandarin Oriental.'],
            ['Al Ustad Special Kebab', 'Al Mussallah Road, Al Fahidi, Bur Dubai, Dubai', 'Al Ustad Special Kebab, Bur Dubai', 'Family-run Iranian kebab house in Bur Dubai, open since 1978.'],
        ],
    ],

    'Cafes' => [
        'photos' => [
            'photo-1554118811-1e0d58224f24', 'photo-1501339847302-ac426a4a7cbb', 'photo-1495474472287-4d71bcdd2085',
            'photo-1509042239860-f550ce710b93', 'photo-1442512595331-e89e73853f31',
        ],
        'items'  => [
            ['Arabian Tea House', 'Al Fahidi Historical Neighbourhood, Bur Dubai, Dubai', 'Arabian Tea House, Al Fahidi, Dubai', 'Courtyard café in a restored house in Al Fahidi, serving Emirati breakfasts, teas and Arabic coffee.'],
            ['Tom&Serg', 'Al Quoz Industrial Area 1, Dubai', 'Tom&Serg, Al Quoz, Dubai', 'Warehouse café in Al Quoz, open since 2013, known for specialty coffee and all-day breakfast.'],
            ['Common Grounds', 'Mall of the Emirates, Al Barsha 1, Dubai', 'Mall of the Emirates, Dubai', 'All-day café from the Tom&Serg team, with specialty coffee and brunch dishes.'],
            ['Nightjar Coffee Roasters', 'Alserkal Avenue, Al Quoz, Dubai', 'Alserkal Avenue, Dubai', 'Specialty coffee roastery and café in the Alserkal Avenue arts district, open since 2017.'],
            ['Seven Fortunes Coffee Roasters', 'Al Quoz Industrial Area, Dubai', 'Al Quoz Industrial Area 3, Dubai', 'Dubai coffee roaster with a tasting bar, known for experimental brews and cupping sessions.'],
            ['Raw Coffee Company', 'Al Quoz Industrial Area 1, Dubai', 'Raw Coffee Company, Al Quoz, Dubai', 'One of Dubai\'s first specialty roasters, with a café at its Al Quoz roastery.'],
            ['% Arabica', 'The Galleria, Al Maryah Island, Abu Dhabi', 'The Galleria Al Maryah Island, Abu Dhabi', 'Minimalist specialty coffee bar from the Kyoto-born brand at The Galleria on Al Maryah Island.'],
            ['Le Café at Emirates Palace', 'Emirates Palace, West Corniche Road, Abu Dhabi', 'Emirates Palace, Abu Dhabi', 'Grand lobby café at Emirates Palace, famous for afternoon tea and its gold-flake cappuccino.'],
            ['Café at Louvre Abu Dhabi', 'Louvre Abu Dhabi, Saadiyat Cultural District, Abu Dhabi', 'Louvre Abu Dhabi', 'Museum café with views across Saadiyat, serving espresso drinks and hand-brewed coffee.'],
            ['Coffee Architecture', 'Mamsha Al Saadiyat, Saadiyat Island, Abu Dhabi', 'Mamsha Al Saadiyat, Abu Dhabi', 'Specialty coffee shop on the Mamsha Al Saadiyat promenade, looking out over the Arabian Gulf.'],
        ],
    ],

    'Spas & Wellness' => [
        'photos' => [
            'photo-1544161515-4ab6ce6db874', 'photo-1540555700478-4be289fbecef', 'photo-1600334129128-685c5582fd35',
            'photo-1515377905703-c4788e51af15',
        ],
        'items'  => [
            ['Talise Spa', 'Madinat Jumeirah, Umm Suqeim 3, Dubai', 'Madinat Jumeirah, Dubai', 'Spa set among waterways and gardens at Madinat Jumeirah, with private treatment villas.'],
            ['Guerlain Spa at One&Only The Palm', 'West Crescent, Palm Jumeirah, Dubai', 'One&Only The Palm, Dubai', 'The UAE\'s first Guerlain spa, with nine treatment suites, a private hammam and an adults-only pool.'],
            ['Saray Spa', 'JW Marriott Marquis Hotel, Business Bay, Dubai', 'JW Marriott Marquis Hotel Dubai', 'Arabian-style spa with a dedicated hammam wing at JW Marriott Marquis in Business Bay.'],
            ['Amara Spa', 'Park Hyatt Dubai, Dubai Creek Golf & Yacht Club, Dubai', 'Park Hyatt Dubai', 'Spa with private treatment suites and outdoor rain showers at Park Hyatt on Dubai Creek.'],
            ['The Ritz-Carlton Spa Dubai', 'The Walk, Jumeirah Beach Residence, Dubai', 'The Ritz-Carlton Dubai, JBR', 'Beachside spa at The Ritz-Carlton on JBR with hammam and holistic treatments.'],
            ['Anantara Spa The Palm', 'East Crescent, Palm Jumeirah, Dubai', 'Anantara The Palm Dubai Resort', 'Thai-inspired spa at Anantara The Palm, with a Turkish hammam and overwater views.'],
            ['Oriental Hammam at One&Only Royal Mirage', 'Al Sufouh, Dubai', 'One&Only Royal Mirage, Dubai', 'Traditional hammam experience under domed ceilings at One&Only Royal Mirage.'],
            ['The Spa at Mandarin Oriental Jumeira', 'Jumeirah Beach Road, Jumeirah 1, Dubai', 'Mandarin Oriental Jumeira, Dubai', 'Contemporary spa at Mandarin Oriental Jumeira with sea views and signature massage rituals.'],
            ['Emirates Palace Spa', 'Emirates Palace, West Corniche Road, Abu Dhabi', 'Emirates Palace, Abu Dhabi', 'Luxury spa at Emirates Palace Mandarin Oriental with hammam and facial treatments.'],
            ['Waldorf Astoria Spa Ras Al Khaimah', 'Vienna Street, Al Hamra, Ras Al Khaimah', 'Waldorf Astoria Ras Al Khaimah', 'Resort spa with hammam and treatment rooms at Waldorf Astoria Ras Al Khaimah.'],
        ],
    ],

    'Beauty Salons' => [
        'photos' => [
            'photo-1560066984-138dadb4c035', 'photo-1522337360788-8b13dee7a37e', 'photo-1604654894610-df63bc536371',
            'photo-1562322140-8baeececf3df',
        ],
        'items'  => [
            ['Tips & Toes', 'Jumeirah Beach Road, Jumeirah, Dubai', 'Jumeirah Beach Road, Jumeirah 1, Dubai', 'Award-winning UAE salon chain for nails, hair and beauty, with branches across several emirates.'],
            ['N.Bar City Walk', 'City Walk, Al Wasl, Dubai', 'City Walk, Dubai', 'Nail bar chain offering manicures, pedicures, lashes and brows, with branches across Dubai.'],
            ['Pastels Salon', 'Jumeirah, Dubai', 'Jumeirah 1, Dubai', 'Luxury salon known for hair, with nails, brows, facials and lashes; branches in Jumeirah and at The Ritz-Carlton JBR.'],
            ['Sisters Beauty Lounge', 'The Dubai Mall, Downtown Dubai, Dubai', 'The Dubai Mall, Dubai', 'Beauty lounge for nails, hair, facials and lash lifts, with its best-known branch in The Dubai Mall.'],
            ['Bedashing Beauty Lounge', 'City Walk, Al Wasl, Dubai', 'City Walk, Dubai', 'UAE beauty lounge chain for manicures, pedicures, nail enhancements and nail art.'],
            ['1847 The Grooming Company', 'The Boulevard, Emirates Towers, Dubai', 'Jumeirah Emirates Towers, Dubai', 'Gentlemen\'s grooming lounge for traditional shaves, haircuts and male treatments.'],
            ['Tips & Toes Abu Dhabi', 'Abu Dhabi', 'Al Khalidiyah, Abu Dhabi', 'Abu Dhabi branch of the Tips & Toes salon chain, for nails, hair and beauty treatments.'],
            ['Sisters Beauty Lounge JBR', 'The Walk, Jumeirah Beach Residence, Dubai', 'The Walk, JBR, Dubai', 'Sisters Beauty Lounge branch on The Walk at JBR.'],
            ['N.Bar Palm Jumeirah', 'Palm Jumeirah, Dubai', 'Nakheel Mall, Palm Jumeirah, Dubai', 'N.Bar nail and beauty bar on Palm Jumeirah.'],
            ['Bedashing Al Barsha', 'Al Barsha, Dubai', 'Al Barsha 1, Dubai', 'Bedashing Beauty Lounge branch in Al Barsha.'],
        ],
    ],

    'Clinics' => [
        'photos' => [
            'photo-1519494026892-80bbd2d6fd0d', 'photo-1586773860418-d37222d8fce3', 'photo-1629909613654-28e377c37b09',
            'photo-1576091160550-2173dba999ef',
        ],
        'items'  => [
            ['Cleveland Clinic Abu Dhabi', 'Al Maryah Island, Abu Dhabi', 'Cleveland Clinic Abu Dhabi', 'Multispecialty hospital on Al Maryah Island, part of the US-based Cleveland Clinic network.'],
            ['Mediclinic City Hospital', 'Dubai Healthcare City, Oud Metha, Dubai', 'Mediclinic City Hospital, Dubai Healthcare City', 'Private multispecialty hospital in Dubai Healthcare City.'],
            ['American Hospital Dubai', 'Oud Metha Road, Oud Metha, Dubai', 'American Hospital Dubai', 'Private hospital in Oud Metha offering a wide range of specialties.'],
            ['King\'s College Hospital London – Dubai', 'Dubai Hills, Dubai', 'King\'s College Hospital Dubai Hills', 'Dubai hospital of the UK\'s King\'s College Hospital, in Dubai Hills.'],
            ['Moorfields Eye Hospital Dubai', 'Dubai Healthcare City, Oud Metha, Dubai', 'Moorfields Eye Hospital Dubai', 'Specialist eye hospital, the Dubai branch of London\'s Moorfields.'],
            ['Aster Hospital Mankhool', 'Al Mankhool, Bur Dubai, Dubai', 'Aster Hospital Mankhool, Dubai', 'Multispecialty hospital in Bur Dubai from the Aster DM Healthcare group.'],
            ['Saudi German Hospital Dubai', 'Al Barsha 3, Dubai', 'Saudi German Hospital Dubai', 'Private multispecialty hospital in Al Barsha.'],
            ['Burjeel Hospital Abu Dhabi', 'Najda Street, Abu Dhabi', 'Burjeel Hospital Abu Dhabi', 'Private multispecialty hospital in central Abu Dhabi.'],
            ['Emirates Hospital Jumeirah', 'Jumeirah Beach Road, Jumeirah 2, Dubai', 'Emirates Hospital Jumeirah, Dubai', 'Private hospital on Jumeirah Beach Road offering outpatient and inpatient care.'],
            ['Dr. Michael\'s Dental Clinic', 'Al Wasl Road, Jumeirah, Dubai', 'Dr Michael\'s Dental Clinic, Dubai', 'Long-established dental clinic in Jumeirah for general, cosmetic and children\'s dentistry.'],
        ],
    ],

    'Gyms & Fitness' => [
        'photos' => [
            'photo-1534438327276-14e5300c3a48', 'photo-1571902943202-507ec2618e8f', 'photo-1540497077202-7c8a3999166f',
            'photo-1517836357463-d25dfeac3438',
        ],
        'items'  => [
            ['The Warehouse Gym Al Quoz', 'Umm Suqeim Road, Al Quoz Industrial Area 3, Dubai', 'Al Quoz Industrial Area 3, Dubai', 'The original Warehouse Gym, with a large CrossFit community, a ladies\' gym and a co-working space.'],
            ['GymNation Al Quoz', 'Al Quoz, Dubai', 'GymNation Al Quoz, Dubai', 'Large, affordable 24/7 gym from the UAE\'s fast-growing GymNation brand.'],
            ['GymNation Al Barsha', 'Al Barsha, Dubai', 'Al Barsha 1, Dubai', 'GymNation branch with 500+ pieces of cardio and strength equipment and free weights.'],
            ['Barry\'s Dubai', 'Central Park Towers, DIFC, Dubai', 'Central Park Towers, DIFC, Dubai', 'Boutique studio for Barry\'s high-intensity Red Room workouts mixing treadmill and floor sessions.'],
            ['UFC Gym JBR', 'Jumeirah Beach Residence, Dubai', 'Jumeirah Beach Residence, Dubai', 'MMA-inspired gym with kickboxing, martial arts and strength classes.'],
            ['Fitness First Business Bay', 'Bay Gate Tower, Business Bay, Dubai', 'Bay Gate Tower, Business Bay, Dubai', 'Fitness First club in Business Bay, part of the chain\'s network across the UAE.'],
            ['Fitness First Dubai Festival City', 'Dubai Festival City Mall, Dubai', 'Dubai Festival City Mall', 'Fitness First club inside Dubai Festival City Mall.'],
            ['Fitness First Abu Dhabi Mall', 'Abu Dhabi Mall, Tourist Club Area, Abu Dhabi', 'Abu Dhabi Mall', 'The largest Fitness First club in Abu Dhabi.'],
            ['CRANK Abu Dhabi', 'Sheikha Fatima Park, Al Bateen, Abu Dhabi', 'Sheikha Fatima Park, Abu Dhabi', 'Home-grown indoor cycling and HIIT studio with mixed and ladies-only classes.'],
            ['CRANK Town Square', 'Town Square, Dubai', 'Town Square Dubai', 'CRANK indoor cycling studio at Town Square Dubai.'],
        ],
    ],

    'Things to Do' => [
        'photos' => [
            'photo-1512453979798-5ea266f8880c', 'photo-1518684079-3c830dcef090', 'photo-1451337516015-6b6e9a44a8a3',
            'photo-1526495124232-a04e1849168c',
        ],
        'items'  => [
            ['At the Top, Burj Khalifa', 'Downtown Dubai, Dubai', 'Burj Khalifa, Dubai', 'Observation decks on the world\'s tallest building, with views across Dubai.'],
            ['Museum of the Future', 'Sheikh Zayed Road, Trade Centre, Dubai', 'Museum of the Future, Dubai', 'Torus-shaped museum with immersive exhibits about future technology and society.'],
            ['Dubai Frame', 'Zabeel Park, Dubai', 'Dubai Frame', '150-metre picture-frame landmark in Zabeel Park, with a glass-floored sky bridge.'],
            ['Sheikh Zayed Grand Mosque', 'Sheikh Rashid Bin Saeed Street, Abu Dhabi', 'Sheikh Zayed Grand Mosque', 'One of the world\'s largest mosques, open to visitors, with white marble domes and a vast courtyard.'],
            ['Louvre Abu Dhabi', 'Saadiyat Cultural District, Abu Dhabi', 'Louvre Abu Dhabi', 'Art and civilisation museum on Saadiyat Island under a vast latticed dome.'],
            ['Ferrari World Abu Dhabi', 'Yas Island, Abu Dhabi', 'Ferrari World Abu Dhabi', 'Ferrari-themed indoor theme park on Yas Island, home to Formula Rossa.'],
            ['Aquaventure Waterpark', 'Atlantis The Palm, Palm Jumeirah, Dubai', 'Aquaventure Waterpark, Dubai', 'Large waterpark at Atlantis The Palm with record-breaking slides and a private beach.'],
            ['Jebel Jais Flight', 'Jebel Jais, Ras Al Khaimah', 'Jebel Jais, Ras Al Khaimah', 'Very long zipline on Jebel Jais, the UAE\'s highest mountain.'],
            ['Al Fahidi Historical Neighbourhood', 'Al Fahidi, Bur Dubai, Dubai', 'Al Fahidi Historical Neighbourhood', 'Restored old quarter with wind-tower houses, galleries, museums and cafés by Dubai Creek.'],
            ['Dubai Miracle Garden', 'Al Barsha South 3, Dubai', 'Dubai Miracle Garden', 'Seasonal flower garden with millions of blooms arranged into large sculptures. Open in the cooler months.'],
        ],
    ],
];
