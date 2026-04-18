<?php
/**
 * Set API keys in WordPress database
 * Run with: docker compose run --rm wpcli eval-file /scripts/set-api-keys.php
 */

// TMDB API Key (v3)
update_option('lh_streaming_tmdb_api_key', '63111ca1e40cffe94d53d67eb13c2413');

// TMDB Bearer Token (v4)
update_option('lh_streaming_tmdb_bearer_token', 'eyJhbGciOiJIUzI1NiJ9.eyJhdWQiOiI2MzExMWNhMWU0MGNmZmU5NGQ1M2Q2N2ViMTNjMjQxMyIsIm5iZiI6MTcxNTc3ODMzMi45MDMsInN1YiI6IjY2NDRiMzFjN2U2NTk4Mjc0NGM1MzgzMCIsInNjb3BlcyI6WyJhcGlfcmVhZCJdLCJ2ZXJzaW9uIjoxfQ.zjdxBi9KG4eGPHUriS1TUKotIv_Rr4O_ByFux3fy8yU');

// YouTube API Key
update_option('lh_streaming_youtube_api_key', 'AIzaSyAyqWU-A0slUUzhstoP5LUpd8SJL3hx1vU');

echo "API keys saved successfully!\n";
echo "- TMDB API Key (v3): " . (get_option('lh_streaming_tmdb_api_key') ? 'SET' : 'NOT SET') . "\n";
echo "- TMDB Bearer Token (v4): " . (get_option('lh_streaming_tmdb_bearer_token') ? 'SET' : 'NOT SET') . "\n";
echo "- YouTube API Key: " . (get_option('lh_streaming_youtube_api_key') ? 'SET' : 'NOT SET') . "\n";
