
<?php

/**
 * SAMMS Protected File Storage
 *
 * Uploaded academic materials are stored outside
 * the public website directory.
 */

if (!defined('SAMMS_STORAGE_PATH')) {

    define(
        'SAMMS_STORAGE_PATH',
        dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR
        . 'private_storage'
        . DIRECTORY_SEPARATOR
        . 'samms_uploads'
    );

}


// Verify that the storage directory exists.

if (!is_dir(SAMMS_STORAGE_PATH)) {

    throw new RuntimeException(
        'SAMMS storage directory does not exist. '
        . 'Please create C:/xampp/private_storage/samms_uploads'
    );

}


// Verify that PHP can write to the directory.

if (!is_writable(SAMMS_STORAGE_PATH)) {

    throw new RuntimeException(
        'SAMMS storage directory is not writable by PHP.'
    );

}
