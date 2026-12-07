<?php

declare(strict_types=1);

namespace DeepFind\Security;

use DeepFind\Settings;

/**
 * Lecture d'un user-agent pour le journal de sécurité : quel robot (Meta, Google, Bing…) et quel mot l'a fait refuser.
 * Purement indicatif (affichage) : le blocage, lui, repose sur la liste « user-agents refusés » des réglages.
 */
final class UserAgents
{
    /** motif (insensible à la casse) => nom affiché, du plus précis au plus général */
    private const KNOWN = [
        'facebookexternalhit|facebookcatalog|facebot|meta-externalagent|meta-externalfetcher|meta-webindexer' => 'Meta (Facebook, Instagram, WhatsApp)',
        'googlebot|googleother|google-inspectiontool|google-extended|adsbot-google|mediapartners-google|storebot-google|apis-google|feedfetcher-google|google-read-aloud' => 'Google',
        'bingbot|bingpreview|msnbot|adidxbot' => 'Bing (Microsoft)',
        'applebot' => 'Apple',
        'gptbot|chatgpt-user|oai-searchbot' => 'OpenAI (ChatGPT)',
        'claudebot|claude-user|claude-searchbot|anthropic-ai' => 'Anthropic (Claude)',
        'perplexitybot|perplexity-user' => 'Perplexity',
        'bytespider|tiktokspider' => 'ByteDance (TikTok)',
        'amazonbot' => 'Amazon',
        'yandex' => 'Yandex',
        'baiduspider' => 'Baidu',
        'petalbot' => 'Huawei (Petal)',
        'duckduckbot|duckassistbot' => 'DuckDuckGo',
        'qwantbot|qwantify' => 'Qwant',
        'linkedinbot' => 'LinkedIn',
        'twitterbot' => 'X (Twitter)',
        'pinterestbot|pinterest/' => 'Pinterest',
        'slackbot|discordbot|telegrambot|whatsapp|skypeuripreview' => 'Aperçu de lien (messagerie)',
        'ahrefsbot|semrushbot|mj12bot|dotbot|dataforseobot|serpstatbot|barkrowler|blexbot|seokicks|screaming frog|sistrix|seznambot' => 'Outil SEO (Ahrefs, Semrush…)',
        'ccbot' => 'Common Crawl',
        'uptimerobot|pingdom|statuscake|site24x7|better ?uptime|monitor' => 'Outil de surveillance',
        'headlesschrome|headless|puppeteer|playwright|selenium|phantomjs|lighthouse' => 'Navigateur automatisé',
        'curl|wget|python|go-http|java/|okhttp|axios|node-fetch|libwww|httpclient|scrapy|postman' => 'Script ou outil technique',
    ];

    /** Nom du robot reconnu, « User-agent vide », « Autre robot » ou « Navigateur » (user-agent ordinaire). */
    public static function name(string $ua): string
    {
        $ua = trim($ua);
        if ($ua === '') {
            return 'User-agent vide';
        }
        foreach (self::KNOWN as $re => $name) {
            if (preg_match('~' . $re . '~i', $ua) === 1) {
                return $name;
            }
        }
        return self::matched($ua) !== '' ? 'Autre robot' : 'Navigateur';
    }

    /** Mot de la liste « user-agents refusés » trouvé dans le user-agent ('' si aucun). */
    public static function matched(string $ua): string
    {
        $patterns = trim(Settings::get('bad_user_agents'));
        if ($patterns === '' || @preg_match('~' . str_replace('~', '\~', $patterns) . '~i', $ua, $m) !== 1) {
            return '';
        }
        return (string) $m[0];
    }

    /** Site d'origine de la requête (nom de domaine seul, depuis Origin ou Referer), '' si inconnu. */
    public static function origin(): string
    {
        foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
            $host = (string) (parse_url((string) ($_SERVER[$h] ?? ''), PHP_URL_HOST) ?? '');
            if ($host !== '' && preg_match('~^[a-z0-9.-]{1,190}$~i', $host) === 1) {
                return strtolower($host);
            }
        }
        return '';
    }
}
