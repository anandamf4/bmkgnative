<?php

if (!function_exists('queryStringParam')) {
    function queryStringParam(string $name, string $default = '', int $maxLength = 500): ?string
    {
        if (!array_key_exists($name, $_GET)) {
            return $default;
        }

        $value = $_GET[$name];
        if (!is_string($value) || strlen($value) > $maxLength) {
            return null;
        }

        return $value;
    }
}

if (!function_exists('queryPositiveIntParam')) {
    function queryPositiveIntParam(string $name, int $default = 1): ?int
    {
        if (!array_key_exists($name, $_GET)) {
            return $default;
        }

        $value = $_GET[$name];
        if (!is_string($value) || preg_match('/^[0-9]{1,9}$/', $value) !== 1) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $integer === false ? null : $integer;
    }
}

if (!function_exists('isJambiAdministrativeCode')) {
    function isJambiAdministrativeCode(string $code, int $level): bool
    {
        $patterns = [
            2 => '/^15\.[0-9]{2}$/',
            3 => '/^15\.[0-9]{2}\.[0-9]{2}$/',
            4 => '/^15\.[0-9]{2}\.[0-9]{2}\.[0-9]{4}$/',
        ];

        return isset($patterns[$level]) && preg_match($patterns[$level], $code) === 1;
    }
}

if (!function_exists('hasValidRequestParameterShapes')) {
    function hasValidRequestParameterShapes(string $route, array $query, array $post): bool
    {
        $searchFields = ['cari', 'q', 'aq'];
        $dateFields = [
            'atgl_mulai',
            'atgl_selesai',
            'tgl_mulai',
            'tgl_selesai',
            'tanggal_mulai',
            'tanggal_selesai',
        ];
        $pageFields = ['page', 'apage', 'bpage', 'p'];

        foreach ($query as $name => $value) {
            if (!is_string($value)) {
                return false;
            }

            if (strlen($value) > 4096) {
                return false;
            }
            if (in_array($name, $searchFields, true) && strlen($value) > 200) {
                return false;
            }
            if (in_array($name, $pageFields, true) && preg_match('/^[1-9][0-9]{0,8}$/', $value) !== 1) {
                return false;
            }
            if (in_array($name, $dateFields, true) && $value !== '') {
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (
                    !$date
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                    || $date->format('Y-m-d') !== $value
                ) {
                    return false;
                }
            }
        }

        $allowedArrayFields = [];
        if (strpos($route, '/dashboard') === 0) {
            $allowedArrayFields['ids'] = 100;
        }
        if (in_array($route, [
            '/dashboard/berita',
            '/dashboard/kegiatan-terkini',
            '/dashboard/ikhtisar-cuaca',
            '/dashboard/potensi-hujan-harian',
            '/dashboard/peringatan-dini-cuaca-3-hari',
            '/dashboard/prakicu-pelabuhan',
            '/dashboard/prakicu-perairan',
        ], true)) {
            $allowedArrayFields['keep_gambar'] = 100;
        }
        if ($route === '/dashboard/indeks-kepuasan-masyarakat') {
            $allowedArrayFields['judul'] = 50;
            $allowedArrayFields['link_url'] = 50;
        }

        foreach ($post as $name => $value) {
            if (!isset($allowedArrayFields[$name])) {
                if (is_array($value)) {
                    return false;
                }
                continue;
            }

            if (!is_array($value) || count($value) > $allowedArrayFields[$name]) {
                return false;
            }

            foreach ($value as $item) {
                if (!is_string($item) && !is_int($item)) {
                    return false;
                }
                if ($name === 'ids') {
                    if (preg_match('/^[1-9][0-9]{0,9}$/', (string) $item) !== 1) {
                        return false;
                    }
                    continue;
                }
                $maxLength = $name === 'judul' ? 120 : ($name === 'link_url' ? 500 : 2048);
                if (strlen((string) $item) > $maxLength) {
                    return false;
                }
            }
        }

        return true;
    }
}
