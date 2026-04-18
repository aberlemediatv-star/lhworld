<?php
/**
 * Fetch full TMDB data for Atoll K
 * Run with: wp eval-file scripts/fetch-atoll-k-tmdb.php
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

// Get TMDB API key
$api_key = get_option('lh_streaming_tmdb_api_key', '');
if (empty($api_key)) {
    WP_CLI::error('TMDB API key not configured. Set it in LH Streaming settings.');
}

$tmdb_id = 43923; // Atoll K TMDB ID

WP_CLI::log("Fetching TMDB data for ID: $tmdb_id");

// Fetch base movie data with credits and translations
$url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
    'api_key' => $api_key,
    'language' => 'en-US',
    'append_to_response' => 'credits,translations',
]);

$response = wp_remote_get($url, ['timeout' => 30]);
if (is_wp_error($response)) {
    WP_CLI::error('Failed to fetch from TMDB: ' . $response->get_error_message());
}

$base_data = json_decode(wp_remote_retrieve_body($response), true);
if (!isset($base_data['id'])) {
    WP_CLI::error('Invalid TMDB response');
}

WP_CLI::log("Movie found: " . $base_data['title']);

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

WP_CLI::log("Director: $director");
WP_CLI::log("Cast: " . implode(', ', $cast));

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

WP_CLI::log("Found " . count($translations) . " translations");
foreach ($translations as $lang => $trans) {
    if (!empty($trans['title'])) {
        WP_CLI::log("  - $lang: " . $trans['title']);
    }
}

// Extract genres and countries
$genres = isset($base_data['genres']) ? array_column($base_data['genres'], 'name') : [];
$countries = [];
if (isset($base_data['production_countries'])) {
    $countries = array_column($base_data['production_countries'], 'name');
}

WP_CLI::log("Genres: " . implode(', ', $genres));
WP_CLI::log("Countries: " . implode(', ', $countries));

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

WP_CLI::success("TMDB data saved for Atoll K (Post ID: $post_id)");
WP_CLI::log("Data includes:");
WP_CLI::log("  - Title: " . $data['title']);
WP_CLI::log("  - Original Title: " . $data['original_title']);
WP_CLI::log("  - Release Date: " . $data['release_date']);
WP_CLI::log("  - Runtime: " . $data['runtime'] . " min");
WP_CLI::log("  - Director: " . $data['director']);
WP_CLI::log("  - Cast: " . implode(', ', array_slice($data['cast'], 0, 5)));
WP_CLI::log("  - Countries: " . implode(', ', $data['countries']));
WP_CLI::log("  - Translations: " . count($translations) . " languages");
