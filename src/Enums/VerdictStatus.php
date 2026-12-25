<?php

namespace VisitorQuery\Laravel\Enums;

enum VerdictStatus: string
{
    /** Checked, and every score is under its threshold. */
    case Clean = 'clean';

    /** Checked, and at least one score reached its threshold. */
    case Flagged = 'flagged';

    /** VisitorQuery has no result for this visitor. */
    case Missing = 'missing';

    /** VisitorQuery could not be asked. */
    case Unavailable = 'unavailable';

    /** Checks are switched off in the config. */
    case Disabled = 'disabled';
}
