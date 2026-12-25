<?php
/**
 * Database Connection Configuration (PDO)
 *
 * Reads credentials from environment variables in cloud/Render deployments
 * (e.g., TiDB Cloud Starter MySQL-compatible mode over TLS) and falls back
 * cleanly to default local XAMPP settings when those variables are not set:
 * - DB_HOST:            localhost
 * - DB_PORT:            3306 (use 4000 for TiDB Cloud Starter)
 * - DB_NAME:            blog_platform
 * - DB_USER:            root
 * - DB_PASSWORD:        (empty; also accepts legacy DB_PASS fallback)
 * - DB_SSL_MODE:        (optional: disabled | preferred | required | verify_ca | verify_identity)
 * - DB_SSL_CA:          (optional CA bundle path, e.g. /etc/ssl/certs/ca-certificates.crt)
 * - DB_SSL_VERIFY:      '1' (default) or '0'
 * - DB_CONNECT_TIMEOUT: (optional integer seconds, default 10)
 */

declare(strict_types=1);

$envRead = static function (string $key, string $default = ''): string {
    $val = getenv($key);
    if ($val === false) {
        return $default;
    }
    return (string) $val;
};

$envPass = getenv('DB_PASSWORD');
if ($envPass === false || $envPass === '') {
    $envPass = getenv('DB_PASS');
}

define('APP_ENV', strtolower(trim($envRead('APP_ENV', 'development'))));
define('DB_HOST', $envRead('DB_HOST', 'localhost'));
define('DB_PORT', (int) ($envRead('DB_PORT', '3306') ?: '3306'));
define('DB_NAME', $envRead('DB_NAME', 'blog_platform'));
define('DB_USER', $envRead('DB_USER', 'root'));
define('DB_PASS', $envPass === false ? '' : (string) $envPass);
define('DB_CHARSET', $envRead('DB_CHARSET', 'utf8mb4'));
define('DB_SSL_MODE', strtolower(trim($envRead('DB_SSL_MODE', ''))));
define('DB_SSL_CA', trim($envRead('DB_SSL_CA', '')));
define('DB_SSL_VERIFY', $envRead('DB_SSL_VERIFY', '1') !== '0');
define('DB_TIMEZONE', $envRead('DB_TIMEZONE', ''));
define('DB_CONNECT_TIMEOUT', max(1, (int) ($envRead('DB_CONNECT_TIMEOUT', '10') ?: '10')));

/**
 * Build PDO options with fail-closed TLS enforcement in production.
 * Supports both DB_SSL_MODE (VELORA convention) and DB_SSL_VERIFY.
 *
 * @return array<int, mixed>
 */
function buildDatabasePdoOptions(
    string $appEnv = APP_ENV,
    string $sslCa = DB_SSL_CA,
    bool $sslVerify = DB_SSL_VERIFY,
    string $sslMode = DB_SSL_MODE,
    int $connectTimeout = DB_CONNECT_TIMEOUT
): array {
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if ($connectTimeout > 0) {
        $options[PDO::ATTR_TIMEOUT] = $connectTimeout;
    }

    $isProduction = strtolower(trim($appEnv)) === 'production';
    $mode = strtolower(trim($sslMode));
    $validModes = ['', 'disabled', 'preferred', 'required', 'verify_ca', 'verify_identity'];

    if (!in_array($mode, $validModes, true)) {
        throw new RuntimeException(
            'Invalid DB_SSL_MODE value. Allowed: disabled, preferred, required, verify_ca, verify_identity.'
        );
    }

    if ($isProduction) {
        if (in_array($mode, ['disabled', 'preferred', 'required'], true)) {
            throw new RuntimeException(
                'Production DB_SSL_MODE must be verify_ca or verify_identity (TLS certificate verification cannot be weakened).'
            );
        }

        if (!$sslVerify) {
            throw new RuntimeException(
                'Production database TLS verification cannot be disabled (DB_SSL_VERIFY must be enabled).'
            );
        }

        if ($sslCa === '') {
            throw new RuntimeException(
                'Production database TLS CA bundle path (DB_SSL_CA) is required.'
            );
        }

        if (!is_file($sslCa) || !is_readable($sslCa)) {
            throw new RuntimeException(
                'Production database TLS CA bundle (DB_SSL_CA) does not exist or is not readable.'
            );
        }

        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        return $options;
    }

    // Non-production: optionally enable TLS when a CA file or strict SSL mode is configured
    if ($mode === 'disabled') {
        return $options;
    }

    if ($sslCa !== '') {
        if (!is_file($sslCa) || !is_readable($sslCa)) {
            throw new RuntimeException(
                'Configured DB_SSL_CA file does not exist or is not readable.'
            );
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $verifyCert = in_array($mode, ['verify_ca', 'verify_identity'], true) ? true : $sslVerify;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = $verifyCert;
    }

    return $options;
}

/**
 * Returns a shared PDO database connection instance.
 *
 * @return PDO
 */
function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    try {
        $options = buildDatabasePdoOptions();
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        if (DB_TIMEZONE !== '') {
            $tzStmt = $pdo->prepare('SET time_zone = :tz');
            $tzStmt->execute([':tz' => DB_TIMEZONE]);
        }
        return $pdo;
    } catch (Throwable $e) {
        // Log technical details server-side instead of exposing credentials to visitors
        error_log('Database connection failed: ' . $e->getMessage());

        http_response_code(500);
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Database Connection Error - BlueInk Blog</title>
            <style>
                body {
                    margin: 0;
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 24px;
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: #1B1D20;
                    color: #EFEFEF;
                }
                .error-card {
                    max-width: 520px;
                    width: 100%;
                    background: #25282D;
                    border: 1px solid #383B40;
                    border-top: 3px solid #FFC928;
                    border-radius: 16px;
                    padding: 32px;
                    box-shadow: 0 14px 34px rgba(17, 19, 21, 0.56);
                }
                h1 {
                    margin: 0 0 12px;
                    font-size: 1.4rem;
                    color: #EFEFEF;
                }
                p, li {
                    color: #A7A9AD;
                    line-height: 1.6;
                    font-size: 0.95rem;
                }
                code {
                    background: #111315;
                    color: #FFC928;
                    padding: 2px 6px;
                    border-radius: 6px;
                    font-size: 0.9em;
                    border: 1px solid #383B40;
                }
            </style>
        </head>
        <body>
            <div class="error-card">
                <h1>Unable to connect to the database</h1>
                <?php if (APP_ENV === 'production'): ?>
                    <p>The service is temporarily unable to reach the database. Please try again in a few moments.</p>
                <?php else: ?>
                    <p>The application could not connect to MySQL. Please check the following:</p>
                    <ol>
                        <li>Ensure <strong>MySQL</strong> is started in the XAMPP Control Panel.</li>
                        <li>Confirm you imported <code>database.sql</code> into phpMyAdmin so the <code>blog_platform</code> database exists.</li>
                        <li>Verify the database credentials inside <code>config/db.php</code> match your local MySQL setup.</li>
                    </ol>
                <?php endif; ?>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}
