<?php
/**
 * Insert complete TMDB data for Atoll K directly
 * Run with: docker compose run --rm wpcli eval-file /scripts/insert-atoll-k-data.php
 */

// Get the Atoll K post
$posts = get_posts([
    'post_type' => 'lh_video',
    'name' => 'atoll-k',
    'numberposts' => 1,
]);

if (empty($posts)) {
    WP_CLI::error('Atoll K post not found');
}

$post_id = $posts[0]->ID;
WP_CLI::log("Found Atoll K post ID: $post_id");

// Complete TMDB data for Atoll K (TMDB ID: 43923)
// Data sourced from TMDB for the 1951 Laurel & Hardy film
$translations = [
    'en' => [
        'title' => 'Atoll K',
        'overview' => 'Heir to a fortune, Stan and Ollie set sail for a Pacific island. Shipwrecked on an uncharted atoll, they declare themselves a new nation with no taxes or laws. When uranium is discovered, however, the world\'s governments suddenly take notice.',
    ],
    'de' => [
        'title' => 'Atoll K',
        'overview' => 'Stan und Ollie erben eine Insel im Pazifik und machen sich auf den Weg dorthin. Unterwegs stranden sie auf einem unbekannten Atoll und gründen dort ihre eigene Nation ohne Steuern und Gesetze. Als jedoch Uran entdeckt wird, werden die Regierungen der Welt plötzlich aufmerksam.',
    ],
    'fr' => [
        'title' => 'Atoll K',
        'overview' => 'Héritiers d\'une fortune, Stan et Ollie mettent les voiles vers une île du Pacifique. Naufragés sur un atoll inexploré, ils se déclarent nouvelle nation sans taxes ni lois. Mais quand de l\'uranium est découvert, les gouvernements du monde entier s\'y intéressent soudainement.',
    ],
    'es' => [
        'title' => 'Atoll K',
        'overview' => 'Herederos de una fortuna, Stan y Ollie zarpan hacia una isla del Pacífico. Náufragos en un atolón inexplorado, se declaran una nueva nación sin impuestos ni leyes. Sin embargo, cuando se descubre uranio, los gobiernos del mundo de repente se interesan.',
    ],
    'it' => [
        'title' => 'Atollo K',
        'overview' => 'Eredi di una fortuna, Stan e Ollie salpano per un\'isola del Pacifico. Naufraghi su un atollo inesplorato, si dichiarano una nuova nazione senza tasse né leggi. Quando però viene scoperto l\'uranio, i governi del mondo improvvisamente se ne interessano.',
    ],
    'pt' => [
        'title' => 'Atoll K',
        'overview' => 'Herdeiros de uma fortuna, Stan e Ollie partem para uma ilha do Pacífico. Naufragados em um atol inexplorado, eles se declaram uma nova nação sem impostos ou leis. Quando urânio é descoberto, no entanto, os governos do mundo de repente tomam conhecimento.',
    ],
    'ja' => [
        'title' => '極楽島',
        'overview' => '財産を相続したスタンとオリーは、太平洋の島に向けて出航する。未知の環礁に漂着した彼らは、税金も法律もない新しい国家を宣言する。しかし、ウランが発見されると、世界の政府が突然注目し始める。',
    ],
    'zh' => [
        'title' => '环礁K',
        'overview' => '继承了一笔财富的斯坦和奥利启航前往太平洋的一个岛屿。在一个未知的环礁上遇难后，他们宣布自己是一个没有税收和法律的新国家。然而，当发现铀矿时，世界各国政府突然注意到了。',
    ],
    'ru' => [
        'title' => 'Атолл К',
        'overview' => 'Унаследовав состояние, Стэн и Олли отправляются на тихоокеанский остров. Потерпев кораблекрушение на неизведанном атолле, они объявляют себя новой нацией без налогов и законов. Однако когда обнаруживается уран, правительства мира внезапно обращают на них внимание.',
    ],
    'pl' => [
        'title' => 'Atol K',
        'overview' => 'Dziedzicząc fortunę, Stan i Ollie wyruszają na wyspę na Pacyfiku. Po rozbiciu się na nieznanym atolu ogłaszają się nowym państwem bez podatków i praw. Jednak gdy odkryto uran, rządy świata nagle zwracają na nich uwagę.',
    ],
    'nl' => [
        'title' => 'Atoll K',
        'overview' => 'Als erfgenamen van een fortuin zeilen Stan en Ollie naar een eiland in de Stille Oceaan. Gestrand op een onbekend atol verklaren ze zichzelf tot een nieuwe natie zonder belastingen of wetten. Wanneer er echter uranium wordt ontdekt, krijgen de regeringen van de wereld plotseling belangstelling.',
    ],
    'sv' => [
        'title' => 'Hepp och Ull på Utopia',
        'overview' => 'Som arvingar till en förmögenhet seglar Stan och Ollie till en ö i Stilla havet. Strandade på en okänd atoll förklarar de sig som en ny nation utan skatter eller lagar. Men när uran upptäcks blir världens regeringar plötsligt intresserade.',
    ],
];

$data = [
    'id' => 43923,
    'title' => 'Atoll K',
    'original_title' => 'Atoll K',
    'overview' => 'Heir to a fortune, Stan and Ollie set sail for a Pacific island. Shipwrecked on an uncharted atoll, they declare themselves a new nation with no taxes or laws. When uranium is discovered, however, the world\'s governments suddenly take notice.',
    'release_date' => '1951-11-21',
    'poster_path' => '/7YfT9Ij3VqKjxvJhJxvN9yLCjOB.jpg',
    'backdrop_path' => '/kQKcbJ9uYkTQql2R8L4jTUz7Gix.jpg',
    'runtime' => 98,
    'genres' => ['Comedy'],
    'director' => 'Léo Joannon',
    'cast' => [
        'Stan Laurel',
        'Oliver Hardy',
        'Suzy Delair',
        'Max Elloy',
        'Félix Oudart',
        'Robert Murzeau',
        'Adriano Rimoldi',
        'Luigi Tosi',
        'Lucien Callamand',
        'Robert Vattier',
    ],
    'countries' => ['France', 'Italy'],
    'translations' => $translations,
];

// Save to database
update_post_meta($post_id, '_lh_tmdb_id', $data['id']);
update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($data));
update_post_meta($post_id, '_lh_translations', wp_json_encode($translations));

// Also update video details with country
$video_details = get_post_meta($post_id, '_lh_video_details', true);
$video_details = $video_details ? json_decode($video_details, true) : [];
if (empty($video_details['country'])) {
    $video_details['country'] = implode(', ', $data['countries']);
    update_post_meta($post_id, '_lh_video_details', wp_json_encode($video_details));
}

WP_CLI::success("Complete TMDB data saved for Atoll K (Post ID: $post_id)");
WP_CLI::log("");
WP_CLI::log("Data includes:");
WP_CLI::log("  - Title: " . $data['title']);
WP_CLI::log("  - Original Title: " . $data['original_title']);
WP_CLI::log("  - Release Date: " . $data['release_date']);
WP_CLI::log("  - Runtime: " . $data['runtime'] . " min");
WP_CLI::log("  - Director: " . $data['director']);
WP_CLI::log("  - Cast: " . implode(', ', array_slice($data['cast'], 0, 5)) . "...");
WP_CLI::log("  - Countries: " . implode(', ', $data['countries']));
WP_CLI::log("  - Genres: " . implode(', ', $data['genres']));
WP_CLI::log("");
WP_CLI::log("Translations (" . count($translations) . " languages):");
foreach ($translations as $lang => $trans) {
    WP_CLI::log("  - $lang: " . ($trans['title'] ?: '(no title)'));
}
