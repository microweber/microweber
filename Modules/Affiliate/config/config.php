<?php

return [
    'name' => 'Affiliate',

    /*
     * Query-string keys that carry a referrer id on an incoming visit, e.g.
     * https://example.com/?affiliate=42 or ?ref=42. The first match wins.
     */
    'query_keys' => ['affiliate', 'ref'],

    /*
     * Cookie that remembers the referrer between the first visit and the
     * eventual registration. Lifetime is in minutes (default 30 days).
     */
    'cookie_name' => 'mw_affiliate',
    'cookie_minutes' => 60 * 24 * 30,

    /*
     * Attribution model:
     *  - 'first' keeps the earliest referrer (ignores later ?affiliate= links)
     *  - 'last'  overwrites with the most recent referrer
     */
    'attribution' => 'first',
];
