
<?php

/**
 * SAMMS System Settings Helper
 *
 * Retrieves application settings from the system_settings table.
 * Provides safe defaults when a setting is unavailable.
 */


// ==========================================
// DEFAULT APPLICATION SETTINGS
// ==========================================

if (!function_exists('samms_setting_defaults')) {

    function samms_setting_defaults(): array
    {
        return [

            // General settings
            'portal_name' => 'SAMMS',

            'institution_name' => 'Yaba College of Technology',

            'support_email' => '',

            'support_phone' => '',


            // Academic settings
            'current_academic_session' => '',


            // Upload settings
            'max_upload_size_mb' => '20',

            'allowed_file_extensions' => 'pdf,doc,docx,ppt,pptx',


            // Maintenance settings
            'maintenance_mode' => '0',

            'maintenance_message' =>
                'SAMMS is temporarily unavailable for scheduled maintenance. Please check back shortly.'

        ];
    }

}


// ==========================================
// LOAD ALL SETTINGS
// ==========================================

if (!function_exists('samms_get_settings')) {

    function samms_get_settings(PDO $pdo): array
    {
        // Cache settings for the current PHP request.
        static $cachedSettings = null;

        if ($cachedSettings !== null) {
            return $cachedSettings;
        }


        // Start with safe default values.
        $cachedSettings = samms_setting_defaults();


        // Retrieve stored settings.
        $query = $pdo->query(
            "SELECT setting_key, setting_value
             FROM system_settings"
        );


        $databaseSettings = $query->fetchAll(PDO::FETCH_KEY_PAIR);


        // Replace defaults with values stored in MySQL.
        foreach ($databaseSettings as $key => $value) {

            if (array_key_exists($key, $cachedSettings)) {

                $cachedSettings[$key] = (string) $value;

            }

        }


        return $cachedSettings;
    }

}


// ==========================================
// GET A SINGLE SETTING
// ==========================================

if (!function_exists('samms_get_setting')) {

    function samms_get_setting(
        PDO $pdo,
        string $key,
        ?string $fallback = null
    ): string {

        $settings = samms_get_settings($pdo);

        if (array_key_exists($key, $settings)) {
            return $settings[$key];
        }

        return $fallback ?? '';
    }

}


// ==========================================
// GET MAXIMUM UPLOAD SIZE
// ==========================================

if (!function_exists('samms_max_upload_size_bytes')) {

    function samms_max_upload_size_bytes(PDO $pdo): int
    {

        $configuredValue = samms_get_setting(
            $pdo,
            'max_upload_size_mb',
            '20'
        );


        $maxSizeMB = filter_var(
            $configuredValue,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 100
                ]
            ]
        );


        // Fall back to 20 MB if the stored value is invalid.
        if ($maxSizeMB === false) {
            $maxSizeMB = 20;
        }


        return (int) $maxSizeMB * 1024 * 1024;
    }

}


// ==========================================
// GET PERMITTED FILE EXTENSIONS
// ==========================================

if (!function_exists('samms_allowed_file_extensions')) {

    function samms_allowed_file_extensions(PDO $pdo): array
    {

        $configuredExtensions = samms_get_setting(
            $pdo,
            'allowed_file_extensions',
            'pdf,doc,docx,ppt,pptx'
        );


        // Formats supported by the SAMMS upload and verification logic.
        $supportedExtensions = [
            'pdf',
            'doc',
            'docx',
            'ppt',
            'pptx'
        ];


        $requestedExtensions = array_map(
            'strtolower',
            array_map(
                'trim',
                explode(',', $configuredExtensions)
            )
        );


        $requestedExtensions = array_unique(
            array_filter($requestedExtensions)
        );


        // Only return formats supported by SAMMS.
        return array_values(
            array_intersect(
                $supportedExtensions,
                $requestedExtensions
            )
        );
    }

}


// ==========================================
// CHECK MAINTENANCE MODE
// ==========================================

if (!function_exists('samms_maintenance_enabled')) {

    function samms_maintenance_enabled(PDO $pdo): bool
    {

        return samms_get_setting(
            $pdo,
            'maintenance_mode',
            '0'
        ) === '1';
    }

}
