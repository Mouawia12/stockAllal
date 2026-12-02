<?php

// Les exercices de Gescomm (App\Models\Exercise) : le menu "السنة المالية", sa banniere, la page des branches
return [
    'title' => 'Exercice',
    'current' => 'Exercice en cours',
    'current_help' => 'ce que l’agent lit dans Gescomm',
    'closed' => 'Exercices clôturés',
    'years' => '{1} 1 exercice clôturé|[2,*] :count exercices clôturés',
    'of_branch' => 'Exercices clôturés de :branch',
    'banner' => 'Vous consultez l’exercice clôturé « :name » de :branch (:from → :to). Toutes les pages le montrent, comme si vous ouvriez sa base dans Gescomm ; « 30 derniers jours » et les autres périodes se comptent jusqu’à son dernier jour.',
    'back' => 'Revenir à l’exercice en cours',
    'pill' => 'Exercice :name',
    'balance_closed' => 'à la clôture de l’exercice :name',
    'counts' => ':sales bons de vente, :purchases bons d’achat, :payments versements',
    'waiting' => 'pas encore arrivé en entier',
    'synced' => 'arrivé en entier :time',
    'none' => 'Pas encore d’exercice clôturé. L’agent 1.0.11 envoie les archives tout seul.',
];
