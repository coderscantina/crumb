<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who stands behind one translated text (decision 0009). Neither is a legal
 * review: that is the file's `reviewed`, and only DE and EN get one.
 */
enum TranslationState: string
{
    /** Drafted by a model from the DE and EN source. No person has checked it. */
    case AiDraft = 'ai-draft';

    /** A person checked it against the source it was made from. */
    case Checked = 'checked';
}
