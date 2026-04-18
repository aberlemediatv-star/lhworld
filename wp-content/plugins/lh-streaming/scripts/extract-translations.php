<?php
/**
 * Script to extract translations from lh-streaming.php and save as JSON files
 * 
 * Run this script once from command line:
 * php extract-translations.php
 * 
 * This will create JSON files in the languages/ directory
 */

// Get the plugin directory
$plugin_dir = dirname(__DIR__);
$main_file = $plugin_dir . '/lh-streaming.php';
$languages_dir = $plugin_dir . '/languages/';

// Create languages directory if it doesn't exist
if (!is_dir($languages_dir)) {
    mkdir($languages_dir, 0755, true);
}

echo "Reading main plugin file...\n";

// Read the main file
$content = file_get_contents($main_file);

// Find the get_translations function and extract the array
// We need to find the pattern: self::$translations_cache = [ ... ];
$pattern = '/self::\$translations_cache\s*=\s*\[/';
if (!preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
    die("Could not find translations array start\n");
}

$start_pos = $matches[0][1] + strlen($matches[0][0]) - 1;

// Find the matching closing bracket
$bracket_count = 1;
$pos = $start_pos + 1;
$len = strlen($content);

while ($bracket_count > 0 && $pos < $len) {
    $char = $content[$pos];
    if ($char === '[') {
        $bracket_count++;
    } elseif ($char === ']') {
        $bracket_count--;
    }
    $pos++;
}

$array_content = substr($content, $start_pos, $pos - $start_pos);

echo "Found translations array (" . strlen($array_content) . " bytes)\n";

// Now we need to parse this PHP array
// Create a temporary file to evaluate it
$temp_file = sys_get_temp_dir() . '/lh_translations_temp.php';
$temp_content = "<?php\nreturn " . $array_content . ";\n";
file_put_contents($temp_file, $temp_content);

echo "Parsing translations...\n";

try {
    $translations = include $temp_file;
} catch (Exception $e) {
    die("Error parsing translations: " . $e->getMessage() . "\n");
}

unlink($temp_file);

if (!is_array($translations)) {
    die("Translations is not an array\n");
}

echo "Found " . count($translations) . " languages\n";

// Save each language as a JSON file
foreach ($translations as $lang_code => $strings) {
    $json_file = $languages_dir . $lang_code . '.json';
    $json = json_encode($strings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    
    if ($json === false) {
        echo "Error encoding $lang_code: " . json_last_error_msg() . "\n";
        continue;
    }
    
    file_put_contents($json_file, $json);
    $count = count($strings);
    echo "Saved $lang_code.json ($count strings)\n";
}

echo "\nDone! JSON files saved to: $languages_dir\n";
echo "\nNext steps:\n";
echo "1. Update lh-streaming.php to use LH_Translations class\n";
echo "2. Remove the hardcoded translations from lh-streaming.php\n";
