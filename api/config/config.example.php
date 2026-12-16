<?php
return [
    'db' => [
        'dsn' => 'mysql:host=DB_HOST;port=3306;dbname=DB_NAME;charset=utf8mb4',
        'user' => 'DB_USER',
        'password' => 'DB_PASSWORD',
    ],
    'discord' => [
        'client_id' => 'DISCORD_CLIENT_ID',
        'client_secret' => 'DISCORD_CLIENT_SECRET',
        'redirect_uri' => 'https://novelneko.fr/api/auth/discord/callback.php',
        'scope' => 'identify guilds.join',
        'guild_id' => 'DISCORD_GUILD_ID',
        'bot_token' => 'DISCORD_BOT_TOKEN',
    ],
    'webhooks' => [
        'connection_log' => '',
    ],
    'session' => [
        'cookie_name' => 'novelneko_session',
        'secure' => true,
        'same_site' => 'Lax',
        'lifetime' => 2592000,
    ],
];
