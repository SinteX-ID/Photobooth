<?php

require __DIR__.'/vendor/autoload.php';

echo Illuminate\Http\Testing\MimeType::from('take.mp4').PHP_EOL;
echo Illuminate\Http\Testing\MimeType::from('take.webm').PHP_EOL;
echo Illuminate\Http\Testing\MimeType::from('take.mov').PHP_EOL;
