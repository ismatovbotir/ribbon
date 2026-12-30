<?php

namespace App\Support;

/**
 * The AI crawlers and assistants Ribbon knows by name: who runs each and
 * what it reads pages for. One list for robots.txt (all are welcome, owner
 * decision 2026-12-30) and for the visit report on the admin SEO page.
 *
 * Keys are the tokens the bots send in their User-Agent and obey in
 * robots.txt. "search" = finds pages for an AI search index, "user" = opens
 * a page because a person asked the assistant about it, "training" =
 * collects text to train models.
 */
class AiBots
{
    /** @var array<string, array{0: string, 1: string}> token => [owner, purpose] */
    public const BOTS = [
        'OAI-SearchBot' => ['OpenAI (ChatGPT)', 'search'],
        'ChatGPT-User' => ['OpenAI (ChatGPT)', 'user'],
        'GPTBot' => ['OpenAI', 'training'],
        'Claude-SearchBot' => ['Anthropic (Claude)', 'search'],
        'Claude-User' => ['Anthropic (Claude)', 'user'],
        'ClaudeBot' => ['Anthropic', 'training'],
        'PerplexityBot' => ['Perplexity', 'search'],
        'Perplexity-User' => ['Perplexity', 'user'],
        'Google-Extended' => ['Google (Gemini)', 'training'],
        'Applebot-Extended' => ['Apple', 'training'],
        'Amazonbot' => ['Amazon', 'search'],
        'meta-externalagent' => ['Meta', 'training'],
        'Bytespider' => ['ByteDance', 'training'],
        'CCBot' => ['Common Crawl', 'training'],
        'YandexAdditional' => ['Yandex (Neuro)', 'search'],
        'DuckAssistBot' => ['DuckDuckGo', 'user'],
        'MistralAI-User' => ['Mistral', 'user'],
    ];

    /** The bot a User-Agent belongs to, or null for people and ordinary search engines. */
    public static function match(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        foreach (array_keys(self::BOTS) as $token) {
            if (stripos($userAgent, $token) !== false) {
                return $token;
            }
        }

        return null;
    }

    /** The whole robots.txt. Private areas sit behind a login anyway; listing them saves the bots the redirect. */
    public static function robotsTxt(): string
    {
        $private = "Disallow: /admin\nDisallow: /seller/\n";

        return "# Ribbon: the public catalog, articles and seller pages are open to search engines and AI assistants.\n"
            .'# A short guide to the site for language models: '.url('/llms.txt')."\n\n"
            ."User-agent: *\n".$private."\n"
            .implode('', array_map(fn (string $token) => "User-agent: {$token}\n", array_keys(self::BOTS)))
            ."Allow: /\n".$private."\n"
            .'Sitemap: '.url('/sitemap.xml')."\n";
    }
}
