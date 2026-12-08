<?php
declare(strict_types=1);
require __DIR__.'/../src/Image.php';
use Tihloh\Prefab\Image\Image;

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD is required for alpha regression tests.\n");
    exit(1);
}
function checkPixel(GdImage $image,int $x,int $y,array $expected): void {
    $actual=imagecolorsforindex($image,imagecolorat($image,$x,$y));
    foreach ($expected as $key=>$value) {
        if ($actual[$key]!==$value) throw new RuntimeException("Pixel ($x,$y) $key: expected $value, got ".$actual[$key]);
    }
}
function png(GdImage $image): string {
    ob_start();
    imagepng($image);
    return ob_get_clean();
}
$source=imagecreatetruecolor(16,16);
imagealphablending($source,false);
imagesavealpha($source,true);
imagefill($source,0,0,imagecolorallocatealpha($source,0,0,0,127));
imagefilledrectangle($source,4,4,7,7,imagecolorallocatealpha($source,180,90,40,64));
imagefilledrectangle($source,8,8,11,11,imagecolorallocatealpha($source,20,100,220,0));
$bytes=png($source);
$tests=[
    'unchanged encode'=>[fn($i)=>$i->resize(1280,1280,false),16,16,[[0,0,['alpha'=>127]],[5,5,['red'=>180,'green'=>90,'blue'=>40,'alpha'=>64]]]],
    'crop'=>[fn($i)=>$i->crop(2,2,12,12),12,12,[[0,0,['alpha'=>127]],[3,3,['red'=>180,'green'=>90,'blue'=>40,'alpha'=>64]],[7,7,['red'=>20,'green'=>100,'blue'=>220,'alpha'=>0]]]],
    'crop then no-op resize'=>[fn($i)=>$i->crop(2,2,12,12)->resize(1280,1280,false),12,12,[[0,0,['alpha'=>127]],[3,3,['alpha'=>64]],[7,7,['alpha'=>0]]]],
    'resize'=>[fn($i)=>$i->resize(8),8,8,[[0,0,['alpha'=>127]],[2,2,['alpha'=>64]],[4,4,['alpha'=>0]]]],
    'cover'=>[fn($i)=>$i->cover(12,16),12,16,[[0,0,['alpha'=>127]],[3,5,['alpha'=>64]],[7,9,['alpha'=>0]]]],
];
foreach ($tests as $name=>[$process,$w,$h,$pixels]) {
    $out=imagecreatefromstring($process(Image::fromString($bytes))->format('png')->encode());
    if (!$out || imagesx($out)!==$w || imagesy($out)!==$h) throw new RuntimeException("Wrong dimensions: $name");
    foreach ($pixels as [$x,$y,$expected]) checkPixel($out,$x,$y,$expected);
    echo "PASS: $name\n";
}
$palette=imagecreate(8,8);
$clear=imagecolorallocate($palette,0,0,0);
imagecolortransparent($palette,$clear);
$opaque=imagecolorallocate($palette,20,100,220);
imagefilledrectangle($palette,3,3,5,5,$opaque);
$out=imagecreatefromstring(Image::fromString(png($palette))->crop(1,1,6,6)->encode());
checkPixel($out,0,0,['alpha'=>127]);
checkPixel($out,3,3,['red'=>20,'green'=>100,'blue'=>220,'alpha'=>0]);
echo "PASS: palette PNG crop\n";
$tmp=tempnam(sys_get_temp_dir(),'prefab-alpha-');
try {
    file_put_contents($tmp,$bytes);
    $out=imagecreatefromstring(Image::open($tmp)->crop(2,2,12,12)->encode());
    checkPixel($out,0,0,['alpha'=>127]);
    checkPixel($out,3,3,['alpha'=>64]);
    echo "PASS: open and crop\n";
} finally {unlink($tmp);}
