<?php

namespace App\Domain;

/** Finds words and signs that tell the sex of an unborn child. The mother's own sex may stand in the text when it says that it is hers. */
final class FetalSex
{
    private const EN = 'male|female|boys?|girls?|sons?|daughters?|xx|xy|penis|penile|scrotum|scrotal|testis|testes|labia|clitoris|he|she|his|her';

    private const BN = 'ছেলে|ছেলের|মেয়ে|মেয়ের|পুত্র|পুত্রসন্তান|কন্যা|কন্যাসন্তান|পুরুষ|মহিলা|নারী|স্ত্রীলিঙ্গ|পুংলিঙ্গ|খোকা|খুকি|খুকী|বালক|বালিকা|এক্সওয়াই|এক্সএক্স';

    /** Pronouns also mean the mother, so they count only in a clause about the child. */
    private const PRONOUNS = ['he', 'she', 'his', 'her'];

    private const CHILD = '/\b(?:f(?:o)?et(?:us|al|uses)|bab(?:y|ies)|child|infant|embryo|twins?|genital\w*)\b|গর্ভের|গর্ভস্থ|শিশু|বাচ্চা|সন্তান|ভ্রূণ|ভ্রুণ/u';

    private const MOTHER = '/\b(?:mother|maternal|patient|pt)\b|মায়ের|(?<!\p{L})মা(?!\p{L}|\p{M})|রোগী/u';

    /** @return list<string> */
    public static function find(string $text): array
    {
        // One spelling for য়, no invisible letters, no letters spread out or cut by signs.
        $text = str_replace(["\u{09DF}", "\u{09DC}", "\u{09DD}"], ["\u{09AF}\u{09BC}", "\u{09A1}\u{09BC}", "\u{09A2}\u{09BC}"], $text);
        $text = preg_replace('/[\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{00AD}]/u', '', $text);
        $text = mb_strtolower(\Normalizer::normalize($text, \Normalizer::FORM_KC) ?: $text);
        $found = [];
        foreach (preg_split('/[.;।\n\r]+/u', $text) as $clause) {
            $joined = preg_replace_callback('/(?<!\p{L})(?:\p{Latin}[\s\-_*.]+){2,}\p{Latin}(?!\p{L})/u', function ($m) {
                $letters = preg_replace('/[^\p{L}]/u', '', $m[0]);

                // "a b o y" is an article and a spread-out word, so the word is looked for inside the letters too.
                return $letters.(preg_match('/female|male|boy|girl/', $letters, $inside) ? ' '.$inside[0] : '');
            }, $clause);
            $joined = preg_replace('/(?<=\bfe)[\s\-_*]+(?=male\b)/u', '', $joined);
            $child = preg_match(self::CHILD, $joined) === 1;
            if (! $child && preg_match(self::MOTHER, $joined) === 1) {
                continue;
            }
            preg_match_all('/(?<![\p{L}\p{M}])(?:'.self::EN.'|'.str_replace("\u{09DF}", "\u{09AF}\u{09BC}", self::BN).')(?![\p{L}\p{M}])|[♂♀⚥⚦⚨⚩👦👧]/u', $joined, $m);
            foreach ($m[0] as $word) {
                if ($child || ! in_array($word, self::PRONOUNS, true)) {
                    $found[] = $word;
                }
            }
        }

        return array_values(array_unique($found));
    }
}
