<?php

namespace App\Services\Certificates;

use App\Services\IdCards\CardLayout;

/** A certificate design: checked exactly like a card design, drawn on one side of an A4 sheet. */
class CertificateLayout extends CardLayout
{
    public function clean(array $in): array
    {
        $out = parent::clean($in);
        $out['paper'] = 'a4';
        $out['back'] = ['enabled' => false, 'elements' => []] + $out['back'];

        return $out;
    }
}
