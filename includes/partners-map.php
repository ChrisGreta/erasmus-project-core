<?php
/**
 * Europe map, partner locations and bundled partner logos.
 *
 * @package ErasmusProjectCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize a place name for lookup.
 */
function epc_partner_map_normalize( $text ) {
	$text = function_exists( 'remove_accents' ) ? remove_accents( (string) $text ) : (string) $text;
	$text = strtolower( $text );
	$text = preg_replace( '/[^a-z0-9]+/', ' ', $text );
	return trim( (string) $text );
}

/**
 * Built-in gazetteer of European cities and regions used to place partners by name.
 */
function epc_partner_map_cities() {
	$cities = array(
		'clermont ferrand' => array( 45.7772, 3.0870, 'Clermont-Ferrand' ),
		'auvergne' => array( 45.7772, 3.0870, 'Clermont-Ferrand' ),
		'le puy en velay' => array( 45.0430, 3.8850, 'Le Puy-en-Velay' ),
		'yzeure' => array( 46.5657, 3.3544, 'Yzeure' ),
		'moulins' => array( 46.5667, 3.3333, 'Moulins' ),
		'aurillac' => array( 44.9309, 2.4449, 'Aurillac' ),
		'vichy' => array( 46.1271, 3.4267, 'Vichy' ),
		'paris' => array( 48.8566, 2.3522, 'Paris' ),
		'lyon' => array( 45.7640, 4.8357, 'Lyon' ),
		'marseille' => array( 43.2965, 5.3698, 'Marseille' ),
		'bordeaux' => array( 44.8378, -0.5792, 'Bordeaux' ),
		'lille' => array( 50.6292, 3.0573, 'Lille' ),
		'toulouse' => array( 43.6047, 1.4442, 'Toulouse' ),
		'nantes' => array( 47.2184, -1.5536, 'Nantes' ),
		'strasbourg' => array( 48.5734, 7.7521, 'Strasbourg' ),
		'rennes' => array( 48.1173, -1.6778, 'Rennes' ),
		'montpellier' => array( 43.6108, 3.8767, 'Montpellier' ),
		'nice' => array( 43.7102, 7.2620, 'Nice' ),
		'rouen' => array( 49.4432, 1.0999, 'Rouen' ),
		'madrid' => array( 40.4168, -3.7038, 'Madrid' ),
		'valladolid' => array( 41.6523, -4.7245, 'Valladolid' ),
		'barcelona' => array( 41.3874, 2.1686, 'Barcelona' ),
		'catalonia' => array( 41.5912, 1.5209, 'Barcelona' ),
		'catalunya' => array( 41.5912, 1.5209, 'Barcelona' ),
		'girona' => array( 41.9794, 2.8214, 'Girona' ),
		'lleida' => array( 41.6176, 0.6200, 'Lleida' ),
		'tarragona' => array( 41.1189, 1.2445, 'Tarragona' ),
		'valencia' => array( 39.4699, -0.3763, 'Valencia' ),
		'sevilla' => array( 37.3891, -5.9845, 'Seville' ),
		'seville' => array( 37.3891, -5.9845, 'Seville' ),
		'malaga' => array( 36.7213, -4.4214, 'Malaga' ),
		'zaragoza' => array( 41.6488, -0.8891, 'Zaragoza' ),
		'bilbao' => array( 43.2630, -2.9350, 'Bilbao' ),
		'san sebastian' => array( 43.3183, -1.9812, 'San Sebastian' ),
		'murcia' => array( 37.9922, -1.1307, 'Murcia' ),
		'palma' => array( 39.5696, 2.6502, 'Palma' ),
		'vienna' => array( 48.2082, 16.3738, 'Vienna' ),
		'wien' => array( 48.2082, 16.3738, 'Vienna' ),
		'graz' => array( 47.0707, 15.4395, 'Graz' ),
		'linz' => array( 48.3069, 14.2858, 'Linz' ),
		'salzburg' => array( 47.8095, 13.0550, 'Salzburg' ),
		'innsbruck' => array( 47.2692, 11.4041, 'Innsbruck' ),
		'naples' => array( 40.8518, 14.2681, 'Naples' ),
		'napoli' => array( 40.8518, 14.2681, 'Naples' ),
		'rome' => array( 41.9028, 12.4964, 'Rome' ),
		'roma' => array( 41.9028, 12.4964, 'Rome' ),
		'milan' => array( 45.4642, 9.1900, 'Milan' ),
		'milano' => array( 45.4642, 9.1900, 'Milan' ),
		'turin' => array( 45.0703, 7.6869, 'Turin' ),
		'torino' => array( 45.0703, 7.6869, 'Turin' ),
		'venice' => array( 45.4408, 12.3155, 'Venice' ),
		'venezia' => array( 45.4408, 12.3155, 'Venice' ),
		'bologna' => array( 44.4949, 11.3426, 'Bologna' ),
		'florence' => array( 43.7696, 11.2558, 'Florence' ),
		'firenze' => array( 43.7696, 11.2558, 'Florence' ),
		'palermo' => array( 38.1157, 13.3615, 'Palermo' ),
		'bari' => array( 41.1171, 16.8719, 'Bari' ),
		'pozzuoli' => array( 40.8230, 14.0771, 'Pozzuoli' ),
		'catania' => array( 37.5079, 15.0830, 'Catania' ),
		'genoa' => array( 44.4056, 8.9463, 'Genoa' ),
		'genova' => array( 44.4056, 8.9463, 'Genoa' ),
		'verona' => array( 45.4384, 10.9916, 'Verona' ),
		'berlin' => array( 52.5200, 13.4050, 'Berlin' ),
		'munich' => array( 48.1351, 11.5820, 'Munich' ),
		'hamburg' => array( 53.5511, 9.9937, 'Hamburg' ),
		'frankfurt' => array( 50.1109, 8.6821, 'Frankfurt' ),
		'cologne' => array( 50.9375, 6.9603, 'Cologne' ),
		'stuttgart' => array( 48.7758, 9.1829, 'Stuttgart' ),
		'dusseldorf' => array( 51.2277, 6.7735, 'Dusseldorf' ),
		'leipzig' => array( 51.3397, 12.3731, 'Leipzig' ),
		'dresden' => array( 51.0504, 13.7373, 'Dresden' ),
		'brussels' => array( 50.8503, 4.3517, 'Brussels' ),
		'bruxelles' => array( 50.8503, 4.3517, 'Brussels' ),
		'antwerp' => array( 51.2194, 4.4025, 'Antwerp' ),
		'ghent' => array( 51.0543, 3.7174, 'Ghent' ),
		'liege' => array( 50.6326, 5.5797, 'Liege' ),
		'amsterdam' => array( 52.3676, 4.9041, 'Amsterdam' ),
		'rotterdam' => array( 51.9244, 4.4777, 'Rotterdam' ),
		'utrecht' => array( 52.0907, 5.1214, 'Utrecht' ),
		'the hague' => array( 52.0705, 4.3007, 'The Hague' ),
		'luxembourg' => array( 49.6116, 6.1319, 'Luxembourg' ),
		'lisbon' => array( 38.7223, -9.1393, 'Lisbon' ),
		'lisboa' => array( 38.7223, -9.1393, 'Lisbon' ),
		'porto' => array( 41.1579, -8.6291, 'Porto' ),
		'coimbra' => array( 40.2033, -8.4103, 'Coimbra' ),
		'braga' => array( 41.5454, -8.4265, 'Braga' ),
		'dublin' => array( 53.3498, -6.2603, 'Dublin' ),
		'cork' => array( 51.8985, -8.4756, 'Cork' ),
		'galway' => array( 53.2707, -9.0568, 'Galway' ),
		'london' => array( 51.5074, -0.1278, 'London' ),
		'manchester' => array( 53.4808, -2.2426, 'Manchester' ),
		'birmingham' => array( 52.4862, -1.8904, 'Birmingham' ),
		'glasgow' => array( 55.8642, -4.2518, 'Glasgow' ),
		'edinburgh' => array( 55.9533, -3.1883, 'Edinburgh' ),
		'bristol' => array( 51.4545, -2.5879, 'Bristol' ),
		'leeds' => array( 53.8008, -1.5491, 'Leeds' ),
		'liverpool' => array( 53.4084, -2.9916, 'Liverpool' ),
		'belfast' => array( 54.5973, -5.9301, 'Belfast' ),
		'cardiff' => array( 51.4816, -3.1791, 'Cardiff' ),
		'stockholm' => array( 59.3293, 18.0686, 'Stockholm' ),
		'gothenburg' => array( 57.7089, 11.9746, 'Gothenburg' ),
		'malmo' => array( 55.6050, 13.0038, 'Malmo' ),
		'copenhagen' => array( 55.6761, 12.5683, 'Copenhagen' ),
		'kobenhavn' => array( 55.6761, 12.5683, 'Copenhagen' ),
		'aarhus' => array( 56.1629, 10.2039, 'Aarhus' ),
		'oslo' => array( 59.9139, 10.7522, 'Oslo' ),
		'bergen' => array( 60.3913, 5.3221, 'Bergen' ),
		'helsinki' => array( 60.1699, 24.9384, 'Helsinki' ),
		'espoo' => array( 60.2055, 24.6559, 'Espoo' ),
		'tampere' => array( 61.4978, 23.7610, 'Tampere' ),
		'warsaw' => array( 52.2297, 21.0122, 'Warsaw' ),
		'krakow' => array( 50.0647, 19.9450, 'Krakow' ),
		'wroclaw' => array( 51.1079, 17.0385, 'Wroclaw' ),
		'gdansk' => array( 54.3520, 18.6466, 'Gdansk' ),
		'poznan' => array( 52.4064, 16.9252, 'Poznan' ),
		'prague' => array( 50.0755, 14.4378, 'Prague' ),
		'praha' => array( 50.0755, 14.4378, 'Prague' ),
		'brno' => array( 49.1951, 16.6068, 'Brno' ),
		'bratislava' => array( 48.1486, 17.1077, 'Bratislava' ),
		'kosice' => array( 48.7164, 21.2611, 'Kosice' ),
		'budapest' => array( 47.4979, 19.0402, 'Budapest' ),
		'debrecen' => array( 47.5316, 21.6273, 'Debrecen' ),
		'ljubljana' => array( 46.0569, 14.5058, 'Ljubljana' ),
		'zagreb' => array( 45.8150, 15.9819, 'Zagreb' ),
		'split' => array( 43.5081, 16.4402, 'Split' ),
		'sarajevo' => array( 43.8563, 18.4131, 'Sarajevo' ),
		'belgrade' => array( 44.7866, 20.4489, 'Belgrade' ),
		'beograd' => array( 44.7866, 20.4489, 'Belgrade' ),
		'podgorica' => array( 42.4304, 19.2594, 'Podgorica' ),
		'skopje' => array( 41.9973, 21.4280, 'Skopje' ),
		'tirana' => array( 41.3275, 19.8187, 'Tirana' ),
		'athens' => array( 37.9838, 23.7275, 'Athens' ),
		'athina' => array( 37.9838, 23.7275, 'Athens' ),
		'thessaloniki' => array( 40.6401, 22.9444, 'Thessaloniki' ),
		'heraklion' => array( 35.3387, 25.1442, 'Heraklion' ),
		'bucharest' => array( 44.4268, 26.1025, 'Bucharest' ),
		'bucuresti' => array( 44.4268, 26.1025, 'Bucharest' ),
		'cluj napoca' => array( 46.7712, 23.6236, 'Cluj-Napoca' ),
		'timisoara' => array( 45.7489, 21.2087, 'Timisoara' ),
		'sofia' => array( 42.6977, 23.3219, 'Sofia' ),
		'plovdiv' => array( 42.1354, 24.7453, 'Plovdiv' ),
		'riga' => array( 56.9496, 24.1052, 'Riga' ),
		'vilnius' => array( 54.6872, 25.2797, 'Vilnius' ),
		'tallinn' => array( 59.4370, 24.7536, 'Tallinn' ),
		'tartu' => array( 58.3776, 26.7290, 'Tartu' ),
		'kyiv' => array( 50.4501, 30.5234, 'Kyiv' ),
		'lviv' => array( 49.8397, 24.0297, 'Lviv' ),
		'odessa' => array( 46.4825, 30.7233, 'Odessa' ),
		'chisinau' => array( 47.0105, 28.8638, 'Chisinau' ),
		'valletta' => array( 35.8989, 14.5146, 'Valletta' ),
		'nicosia' => array( 35.1856, 33.3823, 'Nicosia' ),
		'limassol' => array( 34.7071, 33.0226, 'Limassol' ),
		'zurich' => array( 47.3769, 8.5417, 'Zurich' ),
		'geneva' => array( 46.2044, 6.1432, 'Geneva' ),
		'basel' => array( 47.5596, 7.5886, 'Basel' ),
		'bern' => array( 46.9480, 7.4474, 'Bern' ),
		'lausanne' => array( 46.5197, 6.6323, 'Lausanne' ),
		'vaduz' => array( 47.1410, 9.5209, 'Vaduz' ),
		'andorra' => array( 42.5063, 1.5218, 'Andorra' ),
		'monaco' => array( 43.7384, 7.4246, 'Monaco' ),
		'san marino' => array( 43.9424, 12.4578, 'San Marino' ),
		'pristina' => array( 42.6629, 21.1655, 'Pristina' ),
		'istanbul' => array( 41.0082, 28.9784, 'Istanbul' ),
		'ankara' => array( 39.9334, 32.8597, 'Ankara' ),
		'izmir' => array( 38.4237, 27.1428, 'Izmir' ),
	);
	return apply_filters( 'epc_partner_map_cities', $cities );
}

/**
 * Country centroids and ISO codes as a fallback when no city is given.
 */
function epc_partner_map_countries() {
	$countries = array(
		'france' => array( 46.2, 2.2, 'France', 'FR' ),
		'spain' => array( 40.2, -3.6, 'Spain', 'ES' ),
		'austria' => array( 47.6, 14.1, 'Austria', 'AT' ),
		'italy' => array( 42.8, 12.5, 'Italy', 'IT' ),
		'germany' => array( 51.0, 10.4, 'Germany', 'DE' ),
		'belgium' => array( 50.6, 4.6, 'Belgium', 'BE' ),
		'netherlands' => array( 52.2, 5.5, 'Netherlands', 'NL' ),
		'luxembourg' => array( 49.8, 6.1, 'Luxembourg', 'LU' ),
		'portugal' => array( 39.6, -8.0, 'Portugal', 'PT' ),
		'ireland' => array( 53.2, -8.1, 'Ireland', 'IE' ),
		'united kingdom' => array( 54.0, -2.5, 'United Kingdom', 'GB' ),
		'sweden' => array( 62.0, 15.0, 'Sweden', 'SE' ),
		'denmark' => array( 56.0, 9.5, 'Denmark', 'DK' ),
		'finland' => array( 63.0, 26.0, 'Finland', 'FI' ),
		'norway' => array( 61.0, 9.0, 'Norway', 'NO' ),
		'iceland' => array( 64.9, -18.6, 'Iceland', 'IS' ),
		'poland' => array( 52.1, 19.4, 'Poland', 'PL' ),
		'czechia' => array( 49.8, 15.5, 'Czechia', 'CZ' ),
		'czech republic' => array( 49.8, 15.5, 'Czechia', 'CZ' ),
		'slovakia' => array( 48.7, 19.7, 'Slovakia', 'SK' ),
		'hungary' => array( 47.2, 19.5, 'Hungary', 'HU' ),
		'slovenia' => array( 46.1, 14.8, 'Slovenia', 'SI' ),
		'croatia' => array( 45.1, 15.2, 'Croatia', 'HR' ),
		'bosnia and herzegovina' => array( 43.9, 17.7, 'Bosnia and Herzegovina', 'BA' ),
		'serbia' => array( 44.0, 20.9, 'Serbia', 'RS' ),
		'montenegro' => array( 42.7, 19.4, 'Montenegro', 'ME' ),
		'north macedonia' => array( 41.6, 21.7, 'North Macedonia', 'MK' ),
		'albania' => array( 41.1, 20.2, 'Albania', 'AL' ),
		'greece' => array( 39.0, 22.0, 'Greece', 'GR' ),
		'bulgaria' => array( 42.7, 25.5, 'Bulgaria', 'BG' ),
		'romania' => array( 45.9, 24.9, 'Romania', 'RO' ),
		'moldova' => array( 47.2, 28.5, 'Moldova', 'MD' ),
		'ukraine' => array( 49.0, 31.4, 'Ukraine', 'UA' ),
		'lithuania' => array( 55.2, 23.9, 'Lithuania', 'LT' ),
		'latvia' => array( 56.9, 24.6, 'Latvia', 'LV' ),
		'estonia' => array( 58.7, 25.5, 'Estonia', 'EE' ),
		'switzerland' => array( 46.8, 8.2, 'Switzerland', 'CH' ),
		'malta' => array( 35.9, 14.4, 'Malta', 'MT' ),
		'cyprus' => array( 35.1, 33.2, 'Cyprus', 'CY' ),
		'turkey' => array( 39.0, 35.0, 'Turkey', 'TR' ),
		'kosovo' => array( 42.6, 20.9, 'Kosovo', 'XK' ),
	);
	return apply_filters( 'epc_partner_map_countries', $countries );
}

/**
 * Find a city by its name in a location string.
 */
function epc_partner_map_find_city( $location ) {
	$location = trim( (string) $location );
	if ( '' === $location ) {
		return null;
	}
	$cities = epc_partner_map_cities();
	$key    = epc_partner_map_normalize( $location );
	if ( isset( $cities[ $key ] ) ) {
		return $cities[ $key ];
	}
	$parts = preg_split( '/[,;()\/|]+/', $location );
	foreach ( (array) $parts as $part ) {
		$part_key = epc_partner_map_normalize( $part );
		if ( '' !== $part_key && isset( $cities[ $part_key ] ) ) {
			return $cities[ $part_key ];
		}
	}
	foreach ( $cities as $city_key => $city ) {
		if ( strlen( $city_key ) >= 4 && false !== strpos( $key, $city_key ) ) {
			return $city;
		}
	}
	return null;
}

/**
 * Find country centroid info by name or ISO code.
 */
function epc_partner_map_find_country( $country, $code = '' ) {
	$country_key = epc_partner_map_normalize( $country );
	$code        = strtoupper( trim( (string) $code ) );
	$countries   = epc_partner_map_countries();
	if ( '' !== $country_key && isset( $countries[ $country_key ] ) ) {
		return $countries[ $country_key ];
	}
	if ( '' !== $code ) {
		foreach ( $countries as $info ) {
			if ( isset( $info[3] ) && strtoupper( $info[3] ) === $code ) {
				return $info;
			}
		}
	}
	return null;
}

/**
 * Known current partner names mapped to their city, used only when the location field is empty.
 */
function epc_partner_map_aliases() {
	$aliases = array(
		'greta auvergne' => 'Clermont-Ferrand, France',
		'fundacion eusebio sacristan' => 'Valladolid, Spain',
		'richtungswechsel' => 'Vienna, Austria',
		'centre d iniciatives per a la reinsercio' => 'Barcelona, Spain',
		'cire centre d initiatives pour la reinsertion' => 'Barcelona, Spain',
		'lazzarelle' => 'Naples, Italy',
	);
	return apply_filters( 'epc_partner_map_aliases', $aliases );
}

/**
 * Guess a location from the partner name when no location is filled in.
 */
function epc_partner_map_guess_location( $partner_id ) {
	$title = epc_partner_map_normalize( get_the_title( $partner_id ) );
	foreach ( epc_partner_map_aliases() as $needle => $place ) {
		$needle = epc_partner_map_normalize( $needle );
		if ( '' !== $needle && false !== strpos( $title, $needle ) ) {
			return $place;
		}
	}
	return '';
}

/**
 * Return the best map point for a partner.
 */
function epc_partner_map_point( $partner_id ) {
	$location = trim( (string) epc_site_content_field( $partner_id, 'location' ) );
	if ( '' === $location ) {
		$location = trim( (string) epc_site_content_field( $partner_id, 'city' ) );
	}
	if ( '' === $location ) {
		$location = trim( (string) epc_site_content_field( $partner_id, 'place' ) );
	}
	if ( '' === $location ) {
		$location = epc_partner_map_guess_location( $partner_id );
	}
	if ( '' !== $location ) {
		if ( preg_match( '/^\s*(-?\d+(?:\.\d+)?)\s*[,;]\s*(-?\d+(?:\.\d+)?)\s*$/', $location, $matches ) ) {
			return array( 'lat' => (float) $matches[1], 'lon' => (float) $matches[2], 'label' => $location, 'location' => $location, 'source' => 'coordinates' );
		}
		$city = epc_partner_map_find_city( $location );
		if ( $city ) {
			return array( 'lat' => (float) $city[0], 'lon' => (float) $city[1], 'label' => $city[2], 'location' => $location, 'source' => 'city' );
		}
	}
	$country = trim( wp_strip_all_tags( (string) epc_site_content_field( $partner_id, 'country' ) ) );
	$code    = (string) epc_site_content_field( $partner_id, 'flag_code' );
	if ( function_exists( 'epc_valid_partner_flag_code' ) ) {
		$code = (string) epc_valid_partner_flag_code( $code );
	}
	$country_info = epc_partner_map_find_country( $country, $code );
	if ( $country_info ) {
		$label = '' !== $location ? $location : ( '' !== $country ? $country : $country_info[2] );
		return array( 'lat' => (float) $country_info[0], 'lon' => (float) $country_info[1], 'label' => $label, 'location' => $location, 'source' => 'country' );
	}
	return null;
}

/**
 * Convert latitude and longitude to percentage coordinates on the SVG map.
 */
function epc_partner_map_position( $lat, $lon ) {
	$lon_min = -11.0;
	$lon_max = 34.5;
	$lat_min = 34.2;
	$lat_max = 61.8;
	$x = ( ( (float) $lon - $lon_min ) / ( $lon_max - $lon_min ) ) * 100;
	$y = ( ( $lat_max - (float) $lat ) / ( $lat_max - $lat_min ) ) * 100;
	$x = max( 2, min( 98, $x ) );
	$y = max( 2, min( 98, $y ) );
	return array( round( $x, 2 ), round( $y, 2 ) );
}

/**
 * ISO code used to highlight the partner country on the map.
 */
function epc_partner_map_country_code( $partner_id ) {
	$code = (string) epc_site_content_field( $partner_id, 'flag_code' );
	if ( function_exists( 'epc_valid_partner_flag_code' ) ) {
		$code = (string) epc_valid_partner_flag_code( $code );
	}
	if ( '' !== $code ) {
		return strtoupper( $code );
	}
	$country = trim( wp_strip_all_tags( (string) epc_site_content_field( $partner_id, 'country' ) ) );
	$info    = epc_partner_map_find_country( $country );
	return $info && isset( $info[3] ) ? strtoupper( $info[3] ) : '';
}

/**
 * Seed the location field of the current partners once, when it is empty.
 */
function epc_partner_map_maybe_seed_locations() {
	if ( '2' === (string) get_option( 'epc_partner_map_locations_version', '' ) ) {
		return;
	}
	if ( wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$ids = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page'   => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $ids as $partner_id ) {
		$existing = trim( (string) get_post_meta( $partner_id, 'location', true ) );
		if ( '' !== $existing ) {
			continue;
		}
		$guess = epc_partner_map_guess_location( $partner_id );
		if ( '' !== $guess ) {
			update_post_meta( $partner_id, 'location', $guess );
			update_post_meta( $partner_id, '_epc_location', $guess );
		}
	}
	update_option( 'epc_partner_map_locations_version', '2' );
}
add_action( 'init', 'epc_partner_map_maybe_seed_locations', 35 );

/**
 * Seed the city of a partner as soon as it is created or saved.
 *
 * @param int $partner_id Partner ID.
 * @return void
 */
function epc_partner_map_seed_location_for_partner( $partner_id ) {
	$partner_id = absint( $partner_id );
	if ( ! $partner_id || 'partner' !== get_post_type( $partner_id ) || wp_is_post_revision( $partner_id ) ) {
		return;
	}
	$existing = trim( (string) get_post_meta( $partner_id, 'location', true ) );
	if ( '' !== $existing ) {
		return;
	}
	$guess = epc_partner_map_guess_location( $partner_id );
	if ( '' !== $guess ) {
		update_post_meta( $partner_id, 'location', $guess );
		update_post_meta( $partner_id, '_epc_location', $guess );
	}
}
add_action( 'save_post_partner', 'epc_partner_map_seed_location_for_partner', 20 );

/**
 * Bundled partner logo lookup by partner name or import key.
 */
function epc_partner_bundled_logo( $partner_id ) {
	$title = epc_partner_map_normalize( get_the_title( $partner_id ) );
	$map   = array(
		'greta auvergne' => 'greta.png',
		'richtungswechsel' => 'richtungswechsel.png',
		'fundacion eusebio sacristan' => 'fes.png',
		'centre d iniciatives per a la reinsercio' => 'cire.png',
		'lazzarelle' => 'lazzarelle.png',
	);
	$file  = '';
	foreach ( $map as $needle => $candidate ) {
		if ( false !== strpos( $title, $needle ) ) {
			$file = $candidate;
			break;
		}
	}
	if ( '' === $file ) {
		$key = sanitize_key( (string) get_post_meta( $partner_id, '_epc_import_key', true ) );
		$map = array(
			'p1-greta' => 'greta.png',
			'p2-fes' => 'fes.png',
			'p3-richtungswechsel' => 'richtungswechsel.png',
			'p4-cire' => 'cire.png',
			'p5-lazzarelle' => 'lazzarelle.png',
		);
		if ( isset( $map[ $key ] ) ) {
			$file = $map[ $key ];
		}
	}
	if ( '' === $file ) {
		return array();
	}
	$path = EPC_PATH . 'assets/partners/' . $file;
	if ( ! is_readable( $path ) ) {
		return array();
	}
	$url = function_exists( 'epc_asset_url' ) ? epc_asset_url( 'partners/' . $file ) : plugins_url( 'assets/partners/' . $file, EPC_PLUGIN_FILE );
	return array(
		'path' => $path,
		'url'  => $url,
	);
}

function epc_partner_bundled_logo_url( $partner_id ) {
	$logo = epc_partner_bundled_logo( $partner_id );
	return ! empty( $logo['url'] ) ? (string) $logo['url'] : '';
}

/**
 * Build a same-site URL that serves a bundled plugin asset through PHP.
 * This keeps images, logos, flags and videos available even when static plugin files are not served directly.
 */
function epc_asset_url( $relative ) {
	$relative = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
	if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
		return '';
	}
	return add_query_arg(
		array(
			'action' => 'epc_asset',
			'file'   => $relative,
			'ver'    => EPC_VERSION,
		),
		admin_url( 'admin-ajax.php' )
	);
}

function epc_serve_asset() {
	$relative = isset( $_GET['file'] ) ? ltrim( str_replace( '\\', '/', wp_unslash( (string) $_GET['file'] ) ), '/' ) : '';
	if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
		status_header( 400 );
		exit;
	}
	$ext = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
	$mimes = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'svg'  => 'image/svg+xml',
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
	);
	if ( ! isset( $mimes[ $ext ] ) ) {
		status_header( 403 );
		exit;
	}
	$base = realpath( EPC_PATH . 'assets' );
	$path = realpath( EPC_PATH . 'assets' . DIRECTORY_SEPARATOR . $relative );
	$prefix = $base ? rtrim( $base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR : '';
	if ( ! $base || ! $path || 0 !== strpos( $path, $prefix ) || ! is_file( $path ) ) {
		status_header( 404 );
		exit;
	}
	$size = filesize( $path );
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	status_header( 200 );
	header( 'Content-Type: ' . $mimes[ $ext ] );
	header( 'Content-Length: ' . $size );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: public, max-age=2592000, immutable' );
	if ( 'svg' === $ext ) {
		header( 'Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'' );
	}
	readfile( $path );
	exit;
}
add_action( 'wp_ajax_epc_asset', 'epc_serve_asset' );
add_action( 'wp_ajax_nopriv_epc_asset', 'epc_serve_asset' );

/**
 * URL helper for the bundled demo photos used by block patterns.
 */
function epc_demo_image_url( $filename = '' ) {
	$filename = sanitize_file_name( (string) $filename );
	if ( '' === $filename ) {
		return plugins_url( 'assets/demo/', EPC_PLUGIN_FILE );
	}
	return epc_asset_url( 'demo/' . $filename );
}

/**
 * Render the interactive Europe partner map.
 */
function epc_partners_map_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'title'         => __( 'Our partners across Europe', 'erasmus-project-core' ),
			'intro'         => '',
			'heading_level' => '2',
			'embedded'      => '0',
		),
		$atts,
		'epc_partners_map'
	);
	$partners = get_posts(
		array(
			'post_type'        => 'partner',
			'post_status'      => 'publish',
			'posts_per_page'   => -1,
			'orderby'          => 'title',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	if ( empty( $partners ) ) {
		return '';
	}
	$entries  = array();
	$codes    = array();
	$countries = array();
	foreach ( $partners as $partner ) {
		$point = epc_partner_map_point( $partner->ID );
		if ( ! $point ) {
			continue;
		}
		$position = epc_partner_map_position( $point['lat'], $point['lon'] );
		$code     = epc_partner_map_country_code( $partner->ID );
		if ( '' !== $code ) {
			$codes[ $code ] = true;
		}
		$country = trim( wp_strip_all_tags( (string) epc_site_content_field( $partner->ID, 'country' ) ) );
		if ( '' !== $country ) {
			$countries[ strtolower( $country ) ] = true;
		}
		$entries[] = array( 'partner' => $partner, 'point' => $point, 'x' => $position[0], 'y' => $position[1], 'country' => $country );
	}
	if ( empty( $entries ) ) {
		return '';
	}
	$intro = trim( (string) $atts['intro'] );
	if ( '' === $intro ) {
		$intro = sprintf(
			/* translators: 1: number of partners, 2: number of countries. */
			_n( '%1$d partner organisation across %2$d European country.', '%1$d partner organisations across %2$d European countries.', count( $entries ), 'erasmus-project-core' ),
			count( $entries ),
			max( 1, count( $countries ) )
		);
	}
	$map_file = EPC_PATH . 'assets/maps/europe.svg';
	$svg      = is_readable( $map_file ) ? (string) file_get_contents( $map_file ) : '';
	if ( '' !== $svg ) {
		foreach ( array_keys( $codes ) as $code ) {
			$svg = str_replace( 'data-country="' . esc_attr( $code ) . '"', 'data-country="' . esc_attr( $code ) . '" data-partner="true"', $svg );
		}
	}
	$level = in_array( (string) $atts['heading_level'], array( '1', '2', '3' ), true ) ? (string) $atts['heading_level'] : '2';
	$embedded = filter_var( $atts['embedded'], FILTER_VALIDATE_BOOLEAN );
	ob_start();
	?>
	<div class="epc-map-layout">
		<div class="epc-map-card">
			<div class="epc-map-canvas">
				<?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- local SVG asset. ?>
				<div class="epc-map-markers">
					<?php foreach ( $entries as $entry ) : ?>
						<?php
						$partner = $entry['partner'];
						$label   = get_the_title( $partner->ID );
						$place   = trim( (string) $entry['point']['label'] );
						$full    = $place ? $label . ', ' . $place : $label;
						?>
						<span class="epc-map-marker" style="--epc-x:<?php echo esc_attr( (string) $entry['x'] ); ?>%;--epc-y:<?php echo esc_attr( (string) $entry['y'] ); ?>%;" role="img" aria-label="<?php echo esc_attr( $full ); ?>">
							<span class="epc-map-marker__pin"><?php echo wp_kses_post( epc_site_content_partner_flag( $partner->ID ) ); ?></span>
							<span class="epc-map-marker__label"><?php echo esc_html( $label ); ?></span>
						</span>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<ul class="epc-map-legend" aria-label="<?php esc_attr_e( 'Partners shown on the map', 'erasmus-project-core' ); ?>">
			<?php foreach ( $entries as $entry ) : ?>
				<?php
				$partner = $entry['partner'];
				$acronym = trim( (string) epc_site_content_field( $partner->ID, 'acronym' ) );
				$name    = $acronym ? $acronym : get_the_title( $partner->ID );
				$place   = trim( (string) $entry['point']['label'] );
				$line    = trim( implode( ', ', array_filter( array( $place, $entry['country'] ) ) ) );
				?>
				<li class="epc-map-legend__item">
					<span class="epc-map-legend__flag"><?php echo wp_kses_post( epc_site_content_partner_flag( $partner->ID ) ); ?></span>
					<span class="epc-map-legend__copy">
						<strong><?php echo esc_html( $name ); ?></strong>
						<?php if ( $line ) : ?><span><?php echo esc_html( $line ); ?></span><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
	$layout = ob_get_clean();
	if ( $embedded ) {
		return $layout;
	}
	return '<section id="partners-map" class="epc-section epc-map-section"><div class="epc-container">' . epc_site_content_section_header( (string) $atts['title'], $intro, $level, __( 'Partners across Europe', 'erasmus-project-core' ) ) . $layout . '</div></section>';
}
add_shortcode( 'epc_partners_map', 'epc_partners_map_shortcode' );
