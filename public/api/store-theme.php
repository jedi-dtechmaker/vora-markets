<?php
declare(strict_types=1);

function vora_validate_store_theme(array $settings, mixed $changes): array {
    if (!is_array($changes)) vora_json(422, ['error'=>'Invalid store appearance.']);
    if (array_key_exists('look', $changes)) {
        if (!is_string($changes['look']) || !in_array($changes['look'], ['elegant', 'lisa', 'modern'], true)) vora_json(422, ['error'=>'Choose a valid store design.']);
        $settings['look'] = $changes['look'];
    }
    if (array_key_exists('fontFamily', $changes)) {
        if (!is_string($changes['fontFamily']) || !in_array($changes['fontFamily'], ['modern', 'classic', 'friendly'], true)) vora_json(422, ['error'=>'Choose a valid store font.']);
        $settings['fontFamily'] = $changes['fontFamily'];
    }
    foreach (['primaryColor', 'backgroundColor'] as $key) if (array_key_exists($key, $changes)) {
        if (!is_string($changes[$key]) || !preg_match('/^#[0-9a-fA-F]{6}$/D', $changes[$key])) vora_json(422, ['error'=>'Choose a valid store color.']);
        $settings[$key] = strtolower($changes[$key]);
    }
    return $settings;
}
