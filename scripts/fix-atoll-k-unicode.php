<?php
/**
 * Fix Unicode encoding for Atoll K translations
 * Run with: docker compose run --rm wpcli eval-file /scripts/fix-atoll-k-unicode.php
 */

$post_id = 6; // Atoll K post ID

// Get current data
$tmdb_data = json_decode(get_post_meta($post_id, '_lh_tmdb_data', true), true);
$translations = json_decode(get_post_meta($post_id, '_lh_translations', true), true);

if (!$tmdb_data || !$translations) {
    WP_CLI::error('Could not load existing data');
}

// Fix the translations with proper UTF-8
$translations['ja'] = [
    'title' => '極楽島',
    'overview' => '財産を相続したスタンとオリーは、太平洋の島に向けて出航する。未知の環礁に漂着した彼らは、税金も法律もない新しい国家を宣言する。しかし、ウランが発見されると、世界の政府が突然注目し始める。',
];

$translations['zh'] = [
    'title' => '环礁K',
    'overview' => '继承了一笔财富的斯坦和奥利启航前往太平洋的一个岛屿。在一个未知的环礁上遇难后，他们宣布自己是一个没有税收和法律的新国家。然而，当发现铀矿时，世界各国政府突然注意到了。',
];

$translations['ru'] = [
    'title' => 'Атолл К',
    'overview' => 'Унаследовав состояние, Стэн и Олли отправляются на тихоокеанский остров. Потерпев кораблекрушение на неизведанном атолле, они объявляют себя новой нацией без налогов и законов. Однако когда обнаруживается уран, правительства мира внезапно обращают на них внимание.',
];

$translations['de'] = [
    'title' => 'Atoll K',
    'overview' => 'Stan und Ollie erben eine Insel im Pazifik und machen sich auf den Weg dorthin. Unterwegs stranden sie auf einem unbekannten Atoll und gründen dort ihre eigene Nation ohne Steuern und Gesetze. Als jedoch Uran entdeckt wird, werden die Regierungen der Welt plötzlich aufmerksam.',
];

$translations['fr'] = [
    'title' => 'Atoll K',
    'overview' => "Héritiers d'une fortune, Stan et Ollie mettent les voiles vers une île du Pacifique. Naufragés sur un atoll inexploré, ils se déclarent nouvelle nation sans taxes ni lois. Mais quand de l'uranium est découvert, les gouvernements du monde entier s'y intéressent soudainement.",
];

$translations['es'] = [
    'title' => 'Atoll K',
    'overview' => 'Herederos de una fortuna, Stan y Ollie zarpan hacia una isla del Pacífico. Náufragos en un atolón inexplorado, se declaran una nueva nación sin impuestos ni leyes. Sin embargo, cuando se descubre uranio, los gobiernos del mundo de repente se interesan.',
];

$translations['it'] = [
    'title' => 'Atollo K',
    'overview' => "Eredi di una fortuna, Stan e Ollie salpano per un'isola del Pacifico. Naufraghi su un atollo inesplorato, si dichiarano una nuova nazione senza tasse né leggi. Quando però viene scoperto l'uranio, i governi del mondo improvvisamente se ne interessano.",
];

$translations['pt'] = [
    'title' => 'Atoll K',
    'overview' => 'Herdeiros de uma fortuna, Stan e Ollie partem para uma ilha do Pacífico. Naufragados em um atol inexplorado, eles se declaram uma nova nação sem impostos ou leis. Quando urânio é descoberto, no entanto, os governos do mundo de repente tomam conhecimento.',
];

$translations['pl'] = [
    'title' => 'Atol K',
    'overview' => 'Dziedzicząc fortunę, Stan i Ollie wyruszają na wyspę na Pacyfiku. Po rozbiciu się na nieznanym atolu ogłaszają się nowym państwem bez podatków i praw. Jednak gdy odkryto uran, rządy świata nagle zwracają na nich uwagę.',
];

$translations['sv'] = [
    'title' => 'Hepp och Ull på Utopia',
    'overview' => 'Som arvingar till en förmögenhet seglar Stan och Ollie till en ö i Stilla havet. Strandade på en okänd atoll förklarar de sig som en ny nation utan skatter eller lagar. Men när uran upptäcks blir världens regeringar plötsligt intresserade.',
];

// Update tmdb_data translations too
$tmdb_data['translations'] = $translations;

// Save with JSON_UNESCAPED_UNICODE flag
update_post_meta($post_id, '_lh_tmdb_data', json_encode($tmdb_data, JSON_UNESCAPED_UNICODE));
update_post_meta($post_id, '_lh_translations', json_encode($translations, JSON_UNESCAPED_UNICODE));

WP_CLI::success('Fixed Unicode encoding for all translations');
WP_CLI::log('');
WP_CLI::log('Updated translations:');
foreach ($translations as $lang => $trans) {
    WP_CLI::log("  - $lang: " . mb_substr($trans['title'], 0, 30));
}
