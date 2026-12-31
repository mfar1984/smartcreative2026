<?php

namespace App\Support\Quiz;

/**
 * The names players type to join a quiz.
 *
 * A name goes straight onto a big screen in front of a hall, so it is tidied,
 * and (when the session asks for it) refused if it is a rude word. The check
 * is deliberately modest: whole words for the short ones, so "Hassan" and
 * "Sialkot" are never taken for something else, and anywhere in the name only
 * for words that are nothing but rude. The host can still remove a player the
 * list did not catch.
 */
class QuizNames
{
    public const SHORTEST = 2;
    public const LONGEST = 14;

    /** Refused only as a whole word of the name. */
    private const WORDS = [
        'ass', 'arse', 'sex', 'cum', 'dick', 'cock', 'tits', 'slut', 'whore', 'porn', 'anal', 'rape', 'nazi', 'hitler',
        'babi', 'bodoh', 'sial', 'anjing', 'pantat', 'butoh', 'butuh', 'pepek', 'konek', 'kote', 'lahanat',
        'sundal', 'pelacur', 'bangsat', 'celaka', 'lancau', 'cibai', 'kanina', 'pundek',
    ];

    /** Refused wherever they appear. */
    private const ANYWHERE = [
        'fuck', 'shit', 'bitch', 'pussy', 'nigg', 'faggot', 'asshole', 'bastard', 'cunt', 'wanker', 'motherf',
        'pukimak', 'puki', 'kimak', 'haramjadah', 'anakharam',
    ];

    /** Letters people swap in to get a word past a list. */
    private const DISGUISES = ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's', '!' => 'i'];

    /** One line, no markup, single spaces. */
    public static function tidy(string $name): string
    {
        $name = strip_tags($name);
        $name = (string) preg_replace('/[\p{C}]+/u', '', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return trim($name);
    }

    /** The name as it is compared: "Aiman" and "aiman" are the same name in one quiz. */
    public static function key(string $name): string
    {
        return mb_strtolower(self::tidy($name));
    }

    public static function lengthIsRight(string $name): bool
    {
        $length = mb_strlen($name);

        return $length >= self::SHORTEST && $length <= self::LONGEST;
    }

    public static function isRude(string $name): bool
    {
        $plain = strtr(mb_strtolower($name), self::DISGUISES);
        $words = preg_split('/[^a-z]+/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $squashed = implode('', $words);

        if (in_array($squashed, self::WORDS, true) || array_intersect($words, self::WORDS) !== []) {
            return true;
        }

        foreach (self::ANYWHERE as $word) {
            if (str_contains($squashed, $word)) {
                return true;
            }
        }

        return false;
    }
}
