<?php

namespace App\Services\Import;

use RuntimeException;

/**
 * Le fichier déposé ne peut pas être lu comme un tableau.
 */
class FichierIllisible extends RuntimeException {}
