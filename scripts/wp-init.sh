set -euo pipefail

cd /var/www/html

log() {
  echo "[$(date +%H:%M:%S)] $*"
}

wait_for_wp_files() {
  log "Waiting for WordPress files to appear in /var/www/html (mounted volume)..."
  for i in $(seq 1 90); do
    if [ -f wp-includes/version.php ]; then
      log "WordPress core files detected."
      return 0
    fi
    if [ $((i % 10)) -eq 0 ]; then
      log "Still waiting for core files... (${i}/90)"
    fi
    sleep 2
  done
  log "ERROR: WordPress core files not found after waiting. Is the wordpress container running and initializing the volume?"
  return 1
}

wait_for_db_check() {
  log "Waiting for database to be ready..."
  for i in $(seq 1 90); do
    if wp db check --debug 2>&1 | grep -q "Success"; then
      log "Database connection OK."
      return 0
    fi
    if wp db query "SELECT 1" >/dev/null 2>&1; then
      log "Database connection OK (via query)."
      return 0
    fi
    if [ $((i % 10)) -eq 0 ]; then
      log "Still waiting for DB... (${i}/90)"
      log "Trying: wp db check..."
      wp db check 2>&1 | head -3 || true
    fi
    sleep 2
  done
  log "ERROR: Database not reachable."
  return 1
}

wait_for_wp_files

log "Creating wp-config.php via wp-cli (overwriting docker-entrypoint version)..."
wp config create \
  --dbname="${WORDPRESS_DB_NAME}" \
  --dbuser="${WORDPRESS_DB_USER}" \
  --dbpass="${WORDPRESS_DB_PASSWORD}" \
  --dbhost="${WORDPRESS_DB_HOST:-db:3306}" \
  --skip-check \
  --force

wait_for_db_check

if ! wp core is-installed >/dev/null 2>&1; then
  log "Installing WordPress..."
  wp core install \
    --url="${WORDPRESS_URL}" \
    --title="${WORDPRESS_TITLE}" \
    --admin_user="${WORDPRESS_ADMIN_USER}" \
    --admin_password="${WORDPRESS_ADMIN_PASSWORD}" \
    --admin_email="${WORDPRESS_ADMIN_EMAIL}" \
    --skip-email
else
  log "WordPress already installed. Skipping core install."
fi

log "Configuring permalinks..."
wp option update permalink_structure "/%postname%/" >/dev/null
wp rewrite flush --hard >/dev/null

log "Activating plugin lh-streaming..."
wp plugin activate lh-streaming >/dev/null || true

if ! wp post list --post_type=page --name=catalog --field=ID | grep -qE '^[0-9]+$'; then
  log "Creating page /catalog with [lh_catalog]..."
  wp post create --post_type=page --post_title="Katalog" --post_name="catalog" --post_status=publish --post_content="[lh_catalog]" >/dev/null
else
  log "Catalog page already exists."
fi

if ! wp post list --post_type=lh_video --name=demo-film --field=ID | grep -qE '^[0-9]+$'; then
  log "Creating demo video..."
  VID=$(wp post create --post_type=lh_video --post_title="Demo Film" --post_name="demo-film" --post_status=publish --porcelain)
  wp post meta update "$VID" _lh_streaming_sources "[{\"language\":\"de\",\"label\":\"Deutsch\",\"provider\":\"bunny_hls\",\"value\":\"https://example.com/master.m3u8\",\"brand\":\"\"},{\"language\":\"en\",\"label\":\"English (YouTube)\",\"provider\":\"youtube\",\"value\":\"dQw4w9WgXcQ\",\"brand\":\"Powered by YouTube\"}]" >/dev/null
else
  log "Demo video already exists."
fi

if ! wp post list --post_type=lh_video --name=atoll-k --field=ID | grep -qE '^[0-9]+$'; then
  log "Creating Atoll K video..."
  ATOLL=$(wp post create --post_type=lh_video \
    --post_title="Atoll K" \
    --post_name="atoll-k" \
    --post_status=publish \
    --post_content="Atoll K (auch bekannt als Utopia oder Robinson Crusoeland) ist ein französisch-italienischer Spielfilm aus dem Jahr 1951. Es ist der letzte Film mit dem legendären Komikerduo Stan Laurel und Oliver Hardy." \
    --post_excerpt="Der letzte Film von Laurel & Hardy aus dem Jahr 1951." \
    --porcelain)
  
  wp post meta update "$ATOLL" _lh_streaming_sources '[{"language":"en","label":"English (YouTube)","provider":"youtube","value":"qFLgFqsPVkM","brand":""}]' >/dev/null
  
  wp post meta update "$ATOLL" _lh_tmdb_id "43923" >/dev/null
  
  wp post meta update "$ATOLL" _lh_tmdb_data '{"id":43923,"title":"Atoll K","original_title":"Atoll K","overview":"Stan and Ollie inherit an island in the Pacific Ocean but the voyage to get there proves to be a disaster. Along the way they pick up a stateless man and a stowaway (a young woman fleeing an arranged marriage). When they finally arrive at the island it is barren but they soon discover it is rich in uranium. This makes them the targets of several unscrupulous characters.","release_date":"1951-11-21","runtime":98,"vote_average":5.8,"poster_path":"/7YfT9Ij3VqKjxvJhJxvN9yLCjOB.jpg","backdrop_path":"/kHljJ8PzVIjKLzYGfqLFqxvGtAx.jpg","genres":[{"id":35,"name":"Comedy"}],"credits":{"cast":[{"name":"Stan Laurel","character":"Stan"},{"name":"Oliver Hardy","character":"Ollie"},{"name":"Suzy Delair","character":"Chérie Lamour"},{"name":"Max Elloy","character":"Antoine"}],"crew":[{"name":"Léo Joannon","job":"Director"},{"name":"John Berry","job":"Director"}]}}' >/dev/null
  
  log "Creating Comedy genre..."
  wp term create lh_genre "Comedy" --slug=comedy >/dev/null 2>&1 || true
  wp post term set "$ATOLL" lh_genre comedy >/dev/null
  
  log "Downloading Atoll K poster..."
  POSTER_URL="https://image.tmdb.org/t/p/w500/7YfT9Ij3VqKjxvJhJxvN9yLCjOB.jpg"
  curl -sL "$POSTER_URL" -o /tmp/atoll-k-poster.jpg 2>/dev/null || true
  if [ -f /tmp/atoll-k-poster.jpg ]; then
    ATTACH_ID=$(wp media import /tmp/atoll-k-poster.jpg --title="Atoll K Poster" --post_id="$ATOLL" --porcelain 2>/dev/null || echo "")
    if [ -n "$ATTACH_ID" ]; then
      wp post meta update "$ATOLL" _thumbnail_id "$ATTACH_ID" >/dev/null
      log "Poster attached to Atoll K."
    fi
    rm -f /tmp/atoll-k-poster.jpg
  fi
else
  log "Atoll K video already exists."
fi

log "OK: WordPress initialized"
