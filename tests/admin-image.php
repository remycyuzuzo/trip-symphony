<?php

declare(strict_types=1);

use App\Media\ImageStorage;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

require dirname(__DIR__).'/vendor/autoload.php';

if ('1' !== getenv('TRIP_ADMIN_SMOKE')) {
    throw new LogicException('Run only in the isolated admin smoke test.');
}

$directory = $argv[1];
$filesystem = new Filesystem();
$storage = new ImageStorage($filesystem, dirname(__DIR__).'/var/uploads/images');
$invalid = $directory.'/not-an-image';
$filesystem->dumpFile($invalid, 'Plain text fixture');

try {
    $storage->store(new UploadedFile($invalid, 'picture.png', 'image/png', test: true));
    throw new LogicException('Plain text was accepted as an image.');
} catch (InvalidArgumentException) {
}

$original = $directory.'/valid-image';
imagepng(imagecreatetruecolor(2, 2), $original);
$name = $storage->store(new UploadedFile($original, 'original.jpg', 'image/jpeg', test: true));
$stored = $storage->locate($name);

if (null === $stored || 'image/png' !== $stored['mime'] || !str_ends_with($name, '.png')) {
    throw new LogicException('Stored image did not use its verified format.');
}

echo $name;
