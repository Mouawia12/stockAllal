<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Les numeros d'un client ou d'un fournisseur. Gescomm n'a qu'un champ libre, ou l'on tape tout a la suite :
 * "033.85.12.34./0555 12 34 56 KARIM / 0661-22-33-44" (jusqu'a 77 caracteres, sur stockallal). Chacun est lu a part,
 * ecrit pareil (0555 12 34 56, 033 85 12 34), avec le texte a cote de lui (un nom, "fax"). Rien n'est perdu : ce qui ne
 * se lit pas comme un numero reste tel quel, et la fiche montre le texte de Gescomm quand il y a plus que des numeros.
 */
final class PhoneNumbers
{
    /** Entre deux chiffres d'un meme numero : espaces, points, tirets. */
    private const GAP = '[\s.\-]{0,3}';

    /**
     * @return list<array{number: ?string, tel: ?string, label: ?string}> number null = un texte sans numero lisible
     */
    public static function parse(?string ...$fields): array
    {
        $out = [];
        foreach ($fields as $field) {
            $found = [];
            foreach (preg_split('~[/;|,\r\n]+~u', (string) $field) ?: [] as $part) {
                self::part($part, $found);
            }
            // "0560/123-456", "05/55/12/34/56" : la barre etait dans le numero
            if (str_contains((string) $field, '/') && ! self::readable($found)) {
                $whole = [];
                self::part(str_replace('/', ' ', (string) $field), $whole);
                $found = self::readable($whole) ? $whole : $found;
            }
            foreach ($found as $key => $n) {
                if (is_string($key)) {
                    $out[$key] = ['label' => self::join($out[$key]['label'] ?? null, $n['label'])] + $n;
                } else {
                    $out[] = $n;
                }
            }
        }

        return array_values($out);
    }

    /** Au moins un numero complet (et pas seulement des morceaux). */
    private static function readable(array $numbers): bool
    {
        return array_filter($numbers, fn (array $n) => strlen((string) $n['tel']) >= 9) !== [];
    }

    /**
     * Ceux qui repondent a la recherche d'abord : la liste n'en montre que deux, et l'on doit voir pourquoi il est la.
     *
     * @param  list<array{number: ?string, tel: ?string, label: ?string}>  $numbers
     * @param  list<string>  $terms
     * @return list<array{number: ?string, tel: ?string, label: ?string}>
     */
    public static function matchingFirst(array $numbers, array $terms): array
    {
        $digits = array_filter($terms, fn (string $t) => ctype_digit($t));
        if ($digits === [] || count($numbers) < 2) {
            return $numbers;
        }
        $hits = fn (array $n) => count(array_filter($digits, fn (string $d) => str_contains((string) $n['tel'], $d)));
        usort($numbers, fn (array $a, array $b) => $hits($b) <=> $hits($a));

        return $numbers;
    }

    /**
     * A la suite (bon, releve) : un numero ne se coupe jamais en deux (.tel-no), la ligne passe entre deux. Dans la liste
     * imprimee, un par ligne (print/partners : .tel-item en bloc, .tel-sep cache). Vide = aucun.
     */
    public static function line(?string ...$fields): HtmlString
    {
        return new HtmlString(implode('<span class="tel-sep"> · </span>', array_map(fn (array $n) => '<span class="tel-item">'.implode(' ', array_filter([
            $n['number'] !== null ? '<span class="tel-no">'.e($n['number']).'</span>' : null,
            $n['label'] !== null ? '<bdi>'.e($n['label']).'</bdi>' : null,
        ])).'</span>', self::parse(...$fields))));
    }

    /** @param  array<string, array{number: ?string, tel: ?string, label: ?string}>  $out */
    private static function part(string $part, array &$out): void
    {
        $gap = self::GAP;
        // un numero algerien (mobile 05/06/07 et 09 : 10 chiffres ; fixe : 9), avec 0 ou +213 ; un numero etranger avec
        // + ou 00 ; sinon une suite d'au moins 6 chiffres, gardee comme elle est ecrite
        $pattern = "~(?<!\\d)(?:(?:\\+|00)\\s?213[\\s.\\-()]{0,3}0?[()]{0,2}|0){$gap}(?<local>[5-79](?:{$gap}\\d){8}|[1-48](?:{$gap}\\d){7})(?!\\d)"
            ."|(?<other>(?:\\+|(?<!\\d)00)\\s?[1-9](?:{$gap}\\d){7,13}(?!\\d))"
            ."|(?<rest>(?<!\\d)\\d(?:{$gap}\\d){5,}(?!\\d))~u";
        $count = preg_match_all($pattern, $part, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        if (! $count) {
            $text = self::text($part);
            if ($text === null) {
                return;
            }
            // "0555 12 34 56 / KARIM", "033 85 12 34/35" : la suite du numero d'avant
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['number'] !== null) {
                $out[$last]['label'] = self::join($out[$last]['label'], $text);
            } else {
                $out[] = ['number' => null, 'tel' => null, 'label' => $text];
            }

            return;
        }

        $texts = [];
        $at = 0;
        foreach ($found as $m) {
            $texts[] = self::text(substr($part, $at, $m[0][1] - $at));
            $at = $m[0][1] + strlen($m[0][0]);
        }
        $texts[] = self::text(substr($part, $at));
        // "KARIM 0555.. ALI 0661.." : les noms sont devant ; sinon ils suivent leur numero
        $before = $count > 1 && $texts[0] !== null && $texts[$count] === null;
        foreach ($found as $i => $m) {
            $label = match (true) {
                $count === 1 => self::join($texts[0], $texts[1]),
                $before => $texts[$i],
                $i === 0 => self::join($texts[0], $texts[1]),
                default => $texts[$i + 1],
            };
            $digits = preg_replace('/\D+/', '', (string) ($m['local'][0] ?? $m[0][0]));
            $tel = $m['local'][0] !== null ? '0'.$digits : (str_starts_with(trim($m[0][0]), '+') ? '+' : '').$digits;
            $number = preg_match('/^0\d{8,9}$/', $tel) ? self::format($tel) : trim(preg_replace('/[\s.\-]+/', ' ', $m[0][0]));
            // ecrit deux fois : une seule, avec ce qui est dit a cote
            $out['t'.$tel] = ['number' => $number, 'tel' => $tel, 'label' => self::join($out['t'.$tel]['label'] ?? null, $label)];
        }
    }

    private static function format(string $tel): string
    {
        return strlen($tel) === 10
            ? preg_replace('/^(\d{4})(\d\d)(\d\d)(\d\d)$/', '$1 $2 $3 $4', $tel)
            : preg_replace('/^(\d{3})(\d\d)(\d\d)(\d\d)$/', '$1 $2 $3 $4', $tel);
    }

    /** Le texte entre deux numeros, sans la ponctuation qui les separait ; null s'il ne reste rien. */
    private static function text(string $text): ?string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '', " \t.-_:=*+'\"");

        // "0" : une case qu'on a remplie pour passer
        return preg_match('/[\p{L}1-9]/u', $text) ? $text : null;
    }

    private static function join(?string $a, ?string $b): ?string
    {
        return $a === null || $a === $b ? $b : ($b === null ? $a : $a.' '.$b);
    }
}
