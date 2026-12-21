<?php

namespace App\Support;

class SocialProfiles
{
    public const FIELDS = [
        'instagram' => ['label' => 'Instagram', 'prefix' => 'https://instagram.com/', 'example' => 'instagram.com/yourname'],
        'x' => ['label' => 'X / Twitter', 'prefix' => 'https://x.com/', 'example' => 'x.com/yourname'],
        'tiktok' => ['label' => 'TikTok', 'prefix' => 'https://www.tiktok.com/@', 'example' => 'tiktok.com/@yourname'],
        'linkedin' => ['label' => 'LinkedIn', 'prefix' => 'https://www.linkedin.com/in/', 'example' => 'linkedin.com/in/yourname or linkedin.com/company/yourbrand'],
        'youtube' => ['label' => 'YouTube', 'prefix' => 'https://www.youtube.com/@', 'example' => 'youtube.com/@yourchannel'],
        'facebook' => ['label' => 'Facebook', 'prefix' => 'https://www.facebook.com/', 'example' => 'facebook.com/yourpage'],
    ];

    public const HOSTS = ['instagram.com', 'x.com', 'twitter.com', 'tiktok.com', 'linkedin.com', 'youtube.com', 'youtu.be', 'facebook.com', 'fb.com'];

    public static function normalize(array $socials): array
    {
        foreach ($socials as $platform => $value) {
            if (!isset(self::FIELDS[$platform]) || !is_string($value)) continue;
            $value = trim($value);
            if ($value === '' || preg_match('~\Ahttps?://~i', $value)) {
                $socials[$platform] = $value;
                continue;
            }
            $bare = str_starts_with($value, '//') ? substr($value, 2) : $value;
            $host = preg_replace('/\A(?:www|m|mobile)\./i', '', strtolower(preg_split('~[/?#]~', $bare, 2)[0]));
            if (in_array($host, self::HOSTS, true)) {
                $socials[$platform] = 'https://'.$bare;
                continue;
            }
            if (($platform === 'linkedin' && preg_match('~\A(?:in|company|school|showcase)/[\pL\pN._-]+/?\z~u', $value)) ||
                ($platform === 'youtube' && preg_match('~\A(?:channel|c|user)/[\pL\pN._-]+/?\z~u', $value))) {
                $socials[$platform] = 'https://www.'.($platform === 'linkedin' ? 'linkedin.com/' : 'youtube.com/').$value;
                continue;
            }
            $handle = str_starts_with($value, '@') ? substr($value, 1) : $value;
            $socials[$platform] = preg_match('/\A[\pL\pN_][\pL\pN._-]*\z/u', $handle)
                ? self::FIELDS[$platform]['prefix'].rawurlencode($handle) : $value;
        }
        return $socials;
    }
}
