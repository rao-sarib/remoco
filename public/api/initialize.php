<?php
/**
 * Schema installer — no longer reachable over HTTP.
 *
 * This endpoint used to create the database and seven tables for anyone who
 * requested it, with no authentication, on the reasoning that it only ever
 * CREATEs and returns no data. That still let an unauthenticated caller make
 * the server do schema work on demand, and it meant the schema was maintained
 * here as well as in public/main.php and two dashboards, where the copies had
 * already drifted apart.
 *
 * The schema now lives in database/schema.sql and is applied by
 * database/install.php, which runs from the command line as part of a
 * deployment. No client calls this endpoint; the Flutter app never did.
 *
 * Kept so an older build that still calls it gets a clear answer rather than
 * a 404.
 */
require_once __DIR__ . '/_bootstrap.php';

api_error(
    'Database installation is a deployment step. Run: php database/install.php',
    410
);
