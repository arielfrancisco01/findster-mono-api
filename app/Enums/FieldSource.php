<?php

namespace App\Enums;

enum FieldSource: string
{
    case Manual = 'manual';
    case Ocr = 'ocr';
}
