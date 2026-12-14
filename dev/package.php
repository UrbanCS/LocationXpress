<?php
chdir(dirname(__DIR__));
if (!is_dir('dist')) mkdir('dist');
$zip=new ZipArchive();
$stage=new ZipArchive();
$folder='lx-install-'.str_replace('.','',(string)simplexml_load_file('component/locationxpress.xml')->version);
$stage->open('dist/'.$folder.'.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
$zip->open('dist/com_locationxpress.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('component', FilesystemIterator::SKIP_DOTS)) as $f) {
    $name=str_replace('\\','/',substr($f->getPathname(),10));
    if (!preg_match('~^(locationxpress\.xml|site/locationxpress\.php|admin/(?:lib/|services/)?\w+\.php|media/[\w.-]+\.(png|woff2|js|css|txt|svg))$~',$name) || str_contains($name,'settings.php')) throw new Exception($name);
    $zip->addFile($f->getPathname(),$name);
    $stage->addFile($f->getPathname(),$folder.'/'.$name);
}
$zip->close();
$stage->close();
$portal=new ZipArchive();
$portal->open('dist/lx-gestion-120.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
foreach (['gestion/index.php','gestion/demo/index.php'] as $file) $portal->addFile('standalone/'.$file,$file);
$portal->close();
echo filesize('dist/com_locationxpress.zip')." bytes\n";
