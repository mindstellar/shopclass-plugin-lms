// The admin builder uses the shared outline script; this file only loads it from beside itself.
(function () {
    'use strict';

    var self = document.currentScript;
    if (!self || !self.src) { return; }
    var script = document.createElement('script');
    script.src = self.src.replace(/admin-outline\.js/, 'outline.js');
    (document.head || document.documentElement).appendChild(script);
})();
