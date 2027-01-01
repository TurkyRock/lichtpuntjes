<?php

namespace App\Services;

use App\Models\Article;

final class NewsSpeciesNames
{
    // Only use reviewed equivalents when the source establishes the biological meaning.
    // https://vlinderstichting.nl/vlinder/sleutelbloemvlinder/
    // https://www.verspreidingsatlas.nl/0057
    private const TERMS = [
        '~\bDuke of Burgundy\s+butterfl(?:y|ies)\b~iu' => [
            'Duke of Burgundy butterfly = sleutelbloemvlinder',
            '~\bvorstelingen van Bourgondië\b~iu', 'sleutelbloemvlinders',
        ],
        '~\bpasque\s*flowers?\b~iu' => [
            'pasqueflower = wildemanskruid',
            '~\b(?:pas|paspoort)bloem(?:en)?\b~iu', 'wildemanskruid',
        ],
    ];

    private static function matches(Article $article): iterable
    {
        if ($article->origin !== 'news') return;
        $source = $article->source_title."\n".$article->source_description;
        foreach (self::TERMS as $pattern => $term) {
            if (preg_match($pattern, $source)) yield $term;
        }
    }

    public static function guidance(Article $article): string
    {
        $terms = [];
        foreach (self::matches($article) as [$term]) $terms[] = $term;
        if (!$terms && $article->category !== 'nature') return '';

        return "\nFor incidental species with uncertain names, use the same source-supported broader description in both languages (e.g. butterflies and flowers), or omit the incidental example in both. Never invent rarity, translate a name literally or trust a guessed correction. If the species is central, retain its verified identity and give its source-supported type. Never add species absent from the source."
            .($terms ? "\nVerified equivalents override translation hints and review suggestions: ".implode('; ', $terms).'.' : '');
    }

    // Apply corrections only to new drafts before validation and independent review.
    public static function correct(Article $article, array $draft): array
    {
        if (!is_array($draft['nl'] ?? null)) return $draft;
        foreach (self::matches($article) as [, $pattern, $replacement]) {
            array_walk_recursive($draft['nl'], static function (&$value) use ($pattern, $replacement) {
                if (!is_string($value)) return;
                $value = preg_replace_callback($pattern, static fn($match) =>
                    preg_match('/^\p{Lu}/u', $match[0]) ? ucfirst($replacement) : $replacement, $value);
            });
        }
        return $draft;
    }
}
