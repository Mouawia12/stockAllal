<?php

namespace App\Support;

/**
 * Etat d'une quantite, avec les memes couleurs que la liste des articles de Gescomm (les employes les connaissent) :
 * zero = stock 0 (rouge), negative = stock < 0 (jaune), low = au seuil d'alerte ou en dessous (vert),
 * over = au-dessus du stock max (orange). Couleurs : --zero, --negative, --low, --over (partials/theme).
 * Seuil d'alerte (STOCKALERT) et stock max (STOCKMAX) : ceux de la branche, envoyes a partir de l'agent 1.0.7.
 */
final class StockState
{
    public static function of(?float $qty, ?float $alert = null, ?float $max = null): ?string
    {
        return match (true) {
            $qty === null => null,
            abs($qty) < 0.005 => 'zero',
            $qty < 0 => 'negative',
            $alert !== null && $qty <= $alert => 'low',
            $max !== null && $max > 0 && $qty > $max => 'over',
            default => null,
        };
    }

    /**
     * La quantite reelle d'un article dans plusieurs branches (demande le 13/12/2026) : ce qu'ont celles qui en ont. Une
     * branche en negatif (une vente saisie avant son achat) n'enleve rien a ce qui est sur le rayon d'une autre : 10 ici
     * et -3 la-bas font 10, pas 7. Aucune n'en a : la somme telle quelle, 0 ou negative, pour que le negatif se voie
     * toujours (une seule branche affichee : son stock, comme Gescomm).
     *
     * @param  iterable<int, float>  $branches  le stock net de chaque branche (ses codes fusionnes deja additionnes)
     */
    public static function total(iterable $branches): float
    {
        $stock = collect($branches);
        $has = $stock->filter(fn (float $qty) => $qty >= 0.005);

        return round((float) ($has->isEmpty() ? $stock : $has)->sum(), 2);
    }

    /**
     * Ce que total() laisse de cote : la somme des branches en negatif quand une autre a du stock, sinon 0. A dire la ou
     * le total est a cote des branches : il n'est alors plus leur somme.
     *
     * @param  iterable<int, float>  $branches
     */
    public static function leftOut(iterable $branches): float
    {
        return round((float) collect($branches)->sum() - self::total($branches), 2);
    }
}
