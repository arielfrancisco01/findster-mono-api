<?php

namespace App\Exceptions;

use RuntimeException;

/** Falha do motor OCR. A mensagem é segura para mostrar ao utilizador (sem dados pessoais). */
class OcrException extends RuntimeException {}
