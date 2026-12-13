// Kept for pages that still load this path: the admin builder now loads outline.js itself. This loads it in order.
(function () {
    'use strict';

    var self = document.currentScript;
    if (!self || !self.src) { return; }
    var script = document.createElement('script');
    script.async = false;
    script.src = self.src.replace(/admin-outline\.js/, 'outline.js');
    (document.head || document.documentElement).appendChild(script);
})();
