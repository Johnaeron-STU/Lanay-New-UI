<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this helper from the command line.\n");
}

$input = fopen('php://stdin', 'r');
if ($input === false) {
    fwrite(STDERR, "Could not read the password.\n");
    exit(1);
}
fwrite(STDERR, "Enter a staff password (12+ characters): ");
$password = rtrim((string)fgets($input), "\r\n");
if (strlen($password) < 12) {
    fwrite(STDERR, "Password must contain at least 12 characters.\n");
    exit(1);
}
fwrite(STDOUT, password_hash($password, PASSWORD_DEFAULT) . PHP_EOL);
