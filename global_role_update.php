<?php
$dir = __DIR__;
$replacements = [
    "'Team Leader'" => "'CFS Team Leader'",
    "\"Team Leader\"" => "\"CFS Team Leader\"",
    "'Security'" => "'Security Controller'",
    "\"Security\"" => "\"Security Controller\"",
    "'Doc Clerk'" => "'Documentation Clerk'",
    "\"Doc Clerk\"" => "\"Documentation Clerk\"",
    "'team leader'" => "'cfs team leader'",
    "'security'" => "'security controller'",
    "'doc clerk'" => "'documentation clerk'",
];

function processDir($path, $replacements)
{
    $items = scandir($path);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..')
            continue;
        $fullPath = $path . DIRECTORY_SEPARATOR . $item;

        if (is_dir($fullPath)) {
            if ($item !== '.git' && $item !== 'vendor') {
                processDir($fullPath, $replacements);
            }
        } elseif (pathinfo($fullPath, PATHINFO_EXTENSION) === 'php' || pathinfo($fullPath, PATHINFO_EXTENSION) === 'sql') {
            $content = file_get_contents($fullPath);
            $newContent = str_replace(array_keys($replacements), array_values($replacements), $content);
            if ($content !== $newContent) {
                file_put_contents($fullPath, $newContent);
                echo "Updated: $fullPath" . PHP_EOL;
            }
        }
    }
}

processDir($dir, $replacements);
echo "Global update finished." . PHP_EOL;
