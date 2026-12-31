/*
 | A language's word list, in the shapes the game against the computer needs:
 | is this a word, and which words could go in this gap.
 |
 | Built once from the text the server sends (every word that may be played,
 | one a line, in capitals). Only the game against the computer loads it: when
 | two people play, the server is asked instead.
 */

export function createWords(text) {
    const all = new Set();
    const byLength = [];
    // "5:2:K" => every five-letter word with K as its third letter. Filled when first asked.
    const buckets = new Map();

    for (const line of text.split('\n')) {
        const word = line.trim().toUpperCase();

        if (word.length >= 2 && word.length <= 15 && !all.has(word)) {
            all.add(word);
            (byLength[word.length] ??= []).push(word);
        }
    }

    return {
        size: all.size,

        has: (word) => all.has(word),

        ofLength: (length) => byLength[length] ?? [],

        /** Every word of a length with a letter at a place. */
        withLetterAt(length, place, letter) {
            const key = `${length}:${place}:${letter}`;
            let found = buckets.get(key);

            if (!found) {
                found = (byLength[length] ?? []).filter((word) => word[place] === letter);
                buckets.set(key, found);
            }

            return found;
        },
    };
}
