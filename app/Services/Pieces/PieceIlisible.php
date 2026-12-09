<?php

namespace App\Services\Pieces;

use RuntimeException;

/**
 * Le texte de la pièce n'a pas pu être lu (PDF scanné sans OCR, image floue…).
 */
class PieceIlisible extends RuntimeException {}
