<?php

namespace App\Services\Releves;

use RuntimeException;

/**
 * Fichier de relevé que l'on ne sait pas lire : format inconnu, colonnes
 * introuvables, aucune ligne exploitable. Le message s'affiche tel quel.
 */
class ReleveIllisible extends RuntimeException {}
