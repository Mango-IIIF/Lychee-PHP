<?php

/*
 * The cache, as Laravel's defaults (the store is CACHE_STORE in .env), except that nothing read
 * back from it is unserialised into PHP objects.
 */
return [

    'serializable_classes' => false,

];
