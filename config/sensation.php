<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Obsidian notes path
    |--------------------------------------------------------------------------
    |
    | Absolute path to the Obsidian vault the site content is generated from.
    | The content-sync command reads markdown from here and writes rendered
    | pages into the project `content/` directory.
    |
    */

    'notes_path' => env('SENSATION_NOTES_PATH', '/home/cgeorgel/Brain/personal/boat'),

];
