<?php
// Database section of /var/www/html/wp-config.php on web01.
// Placeholders only. Never commit the real file.

define( 'DB_NAME',     'wordpress' );
define( 'DB_USER',     'wpuser' );
define( 'DB_PASSWORD', 'YOUR_DB_PASSWORD' );   // set on db01 with: read -s WPPASS
define( 'DB_HOST',     '10.0.2.10' );          // db01 private IP, reachable only from web-sg
define( 'DB_CHARSET',  'utf8mb4' );
define( 'DB_COLLATE',  '' );

// Paste fresh keys and salts from https://api.wordpress.org/secret-key/1.1/salt/
// define( 'AUTH_KEY', 'YOUR_UNIQUE_PHRASE' );  ... (8 lines)
