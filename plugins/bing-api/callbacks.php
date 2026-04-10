<?php

use Option;

return [
    App\Events\PluginWasEnabled::class => function () {
        Option::set('home_pic_url','https://cn.bing.com/th?id=OHR.CardinalfishAnemone_EN-US1278259894_1920x1080.jpg');
    },

    App\Events\PluginWasDisabled::class => function () {
        Option::set('home_pic_url','/app/bg.webp');
    }
];