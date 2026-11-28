<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Event;

use Stijnhau\HelpBundle\Model\AbstractHelpSection;
use Stijnhau\ModerationBundle\Model\ModeratableUserInterface;

/** A section was created, updated, moved or (just before it goes) deleted - one of the HelpAdmin::* constants. */
final class HelpChangedEvent
{
    public function __construct(
        public readonly string $action,
        public readonly AbstractHelpSection $section,
        public readonly ModeratableUserInterface $admin,
    ) {
    }
}
