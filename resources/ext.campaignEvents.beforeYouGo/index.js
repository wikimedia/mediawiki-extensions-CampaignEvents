'use strict';

// Placeholder, so that the rules that load this module can be tested. The editor session logic
// and the prompt are added in other tasks (T445494, T445498).
mw.log( 'ext.campaignEvents.beforeYouGo: loaded' );

// The prompt uses the save flow (T445412).
module.exports = require( './editLater.js' );
