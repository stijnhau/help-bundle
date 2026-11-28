<?php

declare(strict_types=1);

namespace Stijnhau\HelpBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\HelpBundle\Model\AbstractHelpSection;

#[ORM\Entity]
class HelpSection extends AbstractHelpSection
{
}
