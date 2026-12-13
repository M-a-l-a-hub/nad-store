<?php

declare(strict_types=1);

use App\Support\Csrf;
use App\Support\ViewHelpers;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__) . '/templates';
$twig = new Environment(new FilesystemLoader($root));
$twig->addExtension(new ViewHelpers(new Csrf()));

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$count = 0;
foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'twig') continue;
    $name = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
    $twig->load($name);
    $count++;
}
fwrite(STDOUT, "OK — {$count} templates Twig compilés.\n");
