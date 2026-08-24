<?php

/**
 * Experimental MAX Digital ID partner-client skeleton.
 *
 * The JSON schema is private and must come from your MAX onboarding documents.
 * Run only with a separate Digital ID credential, never a Bot token:
 *
 *   MAX_DIGITAL_ID_TOKEN=... MAX_DIGITAL_ID_REQUEST_FILE=request.json php examples/digital_id.php
 */

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Maxoxide\DigitalIdClient;

$token = getenv('MAX_DIGITAL_ID_TOKEN');
$requestFile = getenv('MAX_DIGITAL_ID_REQUEST_FILE');
if ($token === false || $token === '' || $requestFile === false || $requestFile === '') {
    fwrite(STDERR, "MAX_DIGITAL_ID_TOKEN and MAX_DIGITAL_ID_REQUEST_FILE are required.\n");
    exit(1);
}
$json = file_get_contents($requestFile);
if ($json === false) {
    fwrite(STDERR, "Cannot read the Digital ID request file.\n");
    exit(1);
}
$request = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
$response = (new DigitalIdClient($token))->verifyAgeRaw($request);

// Process $response according to your private onboarding schema. Do not log it.
echo 'Digital ID response received and decoded.' . PHP_EOL;
