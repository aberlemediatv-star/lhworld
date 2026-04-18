<?php
/**
 * Fetch full TMDB data for Babes in Toyland
 * Run with: docker compose exec wordpress php /var/www/html/scripts/fetch-babes-in-toyland.php
 */

// Load WordPress
require_once('/var/www/html/wp-load.php');

echo "=== Fetching TMDB data for Babes in Toyland ===\n\n";

// Find the Babes in Toyland post by searching for it
$posts = get_posts([
    'post_type' => 'lh_video',
    's' => 'Babes in Toyland',
    'numberposts' => 10,
]);

// Also try by slug variations
if (empty($posts)) {
    $posts = get_posts([
        'post_type' => 'lh_video',
        'name' => 'babes-in-toyland',
        'numberposts' => 1,
    ]);
}

// Also try partial title match
if (empty($posts)) {
    global $wpdb;
    $results = $wpdb->get_results(
        "SELECT ID, post_title FROM {$wpdb->posts} 
         WHERE post_type = 'lh_video' 
         AND (post_title LIKE '%Babes%Toyland%' OR post_title LIKE '%Toyland%')
         AND post_status IN ('publish', 'draft', 'private')
         LIMIT 5"
    );
    if (!empty($results)) {
        echo "Found posts by title search:\n";
        foreach ($results as $r) {
            echo "  - ID {$r->ID}: {$r->post_title}\n";
        }
        $posts = [get_post($results[0]->ID)];
    }
}

// List all lh_video posts if still not found
if (empty($posts)) {
    echo "Could not find 'Babes in Toyland'. Listing all lh_video posts:\n";
    $all_posts = get_posts([
        'post_type' => 'lh_video',
        'numberposts' => 50,
        'post_status' => ['publish', 'draft', 'private'],
    ]);
    foreach ($all_posts as $p) {
        $tmdb_id = get_post_meta($p->ID, '_lh_tmdb_id', true);
        echo "  - ID {$p->ID}: {$p->post_title} (TMDB: {$tmdb_id})\n";
    }
    die("\nPlease update this script with the correct post slug or ID.\n");
}

$post = $posts[0];
$post_id = $post->ID;
echo "Found post ID: $post_id - {$post->post_title}\n";

// Check current TMDB ID
$current_tmdb_id = get_post_meta($post_id, '_lh_tmdb_id', true);
echo "Current TMDB ID: " . ($current_tmdb_id ?: 'not set') . "\n";

// Get TMDB API credentials
$api_key = get_option('lh_streaming_tmdb_api_key', '');
$bearer_token = get_option('lh_streaming_tmdb_bearer_token', '');

if (empty($api_key) && empty($bearer_token)) {
    die("ERROR: TMDB API not configured. Set it in LH Streaming settings.\n");
}

// TMDB ID for Babes in Toyland (1961) - the Laurel & Hardy related film
// If you have a different version, update this ID
$tmdb_id = $current_tmdb_id ?: 28437;

echo "\nFetching TMDB data for ID: $tmdb_id\n";

// Build request
$request_args = ['timeout' => 30];
if (!empty($bearer_token)) {
    $url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
        'language' => 'en-US',
        'append_to_response' => 'credits,translations',
    ]);
    $request_args['headers'] = [
        'Authorization' => 'Bearer ' . $bearer_token,
        'Content-Type' => 'application/json',
    ];
} else {
    $url = "https://api.themoviedb.org/3/movie/{$tmdb_id}?" . http_build_query([
        'api_key' => $api_key,
        'language' => 'en-US',
        'append_to_response' => 'credits,translations',
    ]);
}

$response = wp_remote_get($url, $request_args);
if (is_wp_error($response)) {
    die("ERROR: Failed to fetch from TMDB: " . $response->get_error_message() . "\n");
}

$base_data = json_decode(wp_remote_retrieve_body($response), true);
if (!isset($base_data['id'])) {
    echo "Response: " . wp_remote_retrieve_body($response) . "\n";
    die("ERROR: Invalid TMDB response\n");
}

echo "Movie found: " . $base_data['title'] . " (" . ($base_data['release_date'] ?? 'unknown') . ")\n";
echo "Backdrop path: " . ($base_data['backdrop_path'] ?? 'NONE') . "\n";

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

// Ensure English is included with base data
if (!isset($translations['en']) || empty($translations['en']['title'])) {
    $translations['en'] = [
        'title' => $base_data['title'] ?? '',
        'overview' => $base_data['overview'] ?? '',
    ];
} else if (empty($translations['en']['overview']) && !empty($base_data['overview'])) {
    $translations['en']['overview'] = $base_data['overview'];
}

echo "\nFound " . count($translations) . " translations:\n";
foreach ($translations as $lang => $trans) {
    $t = !empty($trans['title']) ? substr($trans['title'], 0, 50) : '(no title)';
    $o = !empty($trans['overview']) ? 'yes' : 'no';
    echo "  - $lang: $t (overview: $o)\n";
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
    'title' => $base_data['title'] ?? $translations['en']['title'] ?? '',
    'original_title' => $base_data['original_title'] ?? '',
    'overview' => $base_data['overview'] ?? $translations['en']['overview'] ?? '',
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
update_post_meta($post_id, '_lh_tmdb_data', wp_json_encode($data, JSON_UNESCAPED_UNICODE));
update_post_meta($post_id, '_lh_translations', wp_json_encode($translations, JSON_UNESCAPED_UNICODE));

// Also save video details
$video_details = [
    'runtime' => $data['runtime'],
    'country' => implode(', ', $countries),
    'director' => $director,
    'cast' => implode(', ', $cast),
];
update_post_meta($post_id, '_lh_video_details', wp_json_encode($video_details, JSON_UNESCAPED_UNICODE));

echo "\n=== SUCCESS ===\n";
echo "TMDB data saved for {$post->post_title} (Post ID: $post_id)\n";
echo "Data includes:\n";
echo "  - Title: " . $data['title'] . "\n";
echo "  - Original Title: " . $data['original_title'] . "\n";
echo "  - Release Date: " . $data['release_date'] . "\n";
echo "  - Runtime: " . $data['runtime'] . " min\n";
echo "  - Director: " . $data['director'] . "\n";
echo "  - Cast: " . implode(', ', array_slice($data['cast'], 0, 5)) . "\n";
echo "  - Countries: " . implode(', ', $data['countries']) . "\n";
echo "  - Backdrop: " . ($data['backdrop_path'] ? 'https://image.tmdb.org/t/p/w1280' . $data['backdrop_path'] : 'NONE') . "\n";
echo "  - Translations: " . count($translations) . " languages\n";

// Show some translation samples
echo "\nTranslation samples:\n";
$sample_langs = ['de', 'fr', 'es', 'it', 'pt'];
foreach ($sample_langs as $lang) {
    if (isset($translations[$lang])) {
        echo "  - $lang: " . ($translations[$lang]['title'] ?: '(no title)') . "\n";
    }
}
