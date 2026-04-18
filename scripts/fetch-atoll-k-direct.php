<?php
/**
 * Fetch full TMDB data for Atoll K - Direct PHP script
 * Run with: docker compose exec wordpress php /var/www/html/scripts/fetch-atoll-k-direct.php
 */

// Load WordPress
require_once('/var/www/html/wp-load.php');

echo "=== Fetching TMDB data for Atoll K ===\n\n";

// Get the Atoll K post
$posts = get_posts([
    'post_type' => 'lh_video',
    'name' => 'atoll-k',
    'numberposts' => 1,
]);

if (empty($posts)) {
    die("ERROR: Atoll K post not found\n");
}

$post_id = $posts[0]->ID;
echo "Found Atoll K post ID: $post_id\n";

// Get TMDB API key
$api_key = get_option('lh_streaming_tmdb_api_key', '');
if (empty($api_key)) {
    die("ERROR: TMDB API key not configured. Set it in LH Streaming settings.\n");
}

$tmdb_id = 43923; // Atoll K TMDB ID

echo "Fetching TMDB data for ID: $tmdb_id\n";

// Fetch base movie data with credits and translations
$url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
    'api_key' => $api_key,
    'language' => 'en-US',
    'append_to_response' => 'credits,translations',
]);

$response = wp_remote_get($url, ['timeout' => 30]);
if (is_wp_error($response)) {
    die("ERROR: Failed to fetch from TMDB: " . $response->get_error_message() . "\n");
}

$base_data = json_decode(wp_remote_retrieve_body($response), true);
if (!isset($base_data['id'])) {
    die("ERROR: Invalid TMDB response\n");
}

echo "Movie found: " . $base_data['title'] . "\n";

// Extract director and cast
$director = '';
$cast = [];
if (isset($base_data['credits']['crew'])) {
    foreach ($base_data['credits']['crew'] as $person) {
        if ($person['job'] === 'Director') {
            $director = $person['name'];
            break;
        }
    }
}
if (isset($base_data['credits']['cast'])) {
    $cast = array_slice(array_column($base_data['credits']['cast'], 'name'), 0, 10);
}

echo "Director: $director\n";
echo "Cast: " . implode(', ', $cast) . "\n";

// Extract all translations
$translations = [];
if (isset($base_data['translations']['translations'])) {
    foreach ($base_data['translations']['translations'] as $trans) {
        $lang_code = $trans['iso_639_1'] ?? '';
        if ($lang_code && isset($trans['data'])) {
            $title = $trans['data']['title'] ?? '';
            $overview = $trans['data']['overview'] ?? '';
            if ($title || $overview) {
                $translations[$lang_code] = [
                    'title' => $title,
                    'overview' => $overview,
                ];
            }
        }
    }
}

// Ensure English is included
if (!isset($translations['en'])) {
    $translations['en'] = [
        'title' => $base_data['title'] ?? '',
        'overview' => $base_data['overview'] ?? '',
    ];
}

echo "\nFound " . count($translations) . " translations:\n";
foreach ($translations as $lang => $trans) {
    if (!empty($trans['title'])) {
        echo "  - $lang: " . $trans['title'] . "\n";
    }
}

// Extract genres and countries
$genres = isset($base_data['genres']) ? array_column($base_data['genres'], 'name') : [];
$countries = [];
if (isset($base_data['production_countries'])) {
    $countries = array_column($base_data['production_countries'], 'name');
}

echo "\nGenres: " . implode(', ', $genres) . "\n";
echo "Countries: " . implode(', ', $countries) . "\n";

// Build the full data array
$data = [
    'id' => $base_data['id'],
    'title' => $translations['en']['title'] ?? $base_data['title'] ?? '',
    'original_title' => $base_data['original_title'] ?? '',
    'overview' => $translations['en']['overview'] ?? $base_data['overview'] ?? '',
    'release_date' => $base_data['release_date'] ?? '',
    'poster_path' => $base_data['poster_path'] ?? '',
    'backdrop_path' => $base_data['backdrop_path'] ?? '',
    'runtime' => $base_data['runtime'] ?? 0,
    'genres' => $genres,
    'director' => $director,
    'cast' => $cast,
    'countries' => $countries,
    'translations' => $translations,
];

// Save to database
update_post_meta($post_id, '_lh_tmdb_id', $base_data['id']);
update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($data));
update_post_meta($post_id, '_lh_translations', wp_json_encode($translations));

echo "\n=== SUCCESS ===\n";
echo "TMDB data saved for Atoll K (Post ID: $post_id)\n";
echo "Data includes:\n";
echo "  - Title: " . $data['title'] . "\n";
echo "  - Original Title: " . $data['original_title'] . "\n";
echo "  - Release Date: " . $data['release_date'] . "\n";
echo "  - Runtime: " . $data['runtime'] . " min\n";
echo "  - Director: " . $data['director'] . "\n";
echo "  - Cast: " . implode(', ', array_slice($data['cast'], 0, 5)) . "\n";
echo "  - Countries: " . implode(', ', $data['countries']) . "\n";
echo "  - Translations: " . count($translations) . " languages\n";
