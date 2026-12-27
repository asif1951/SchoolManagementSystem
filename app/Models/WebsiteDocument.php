<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One document of an Information page. On the website while it is published. */
class WebsiteDocument extends Model
{
    /** the pages of the Information menu: address => heading */
    public const KINDS = [
        'teaching-permission' => 'Teaching Permission & Recognition Letter',
        'nationalization' => 'Nationalization',
        'statistics-report' => 'Statistics Report',
        'govt-approval' => 'Govt. Approval Letter',
        'mpo-information' => 'MPO Information',
        'citizen-charter' => 'Citizen Charter',
    ];

    protected $fillable = ['kind', 'title', 'authority', 'memo_no', 'issued_on', 'file', 'published'];

    protected $casts = [
        'issued_on' => 'date:Y-m-d',
        'published' => 'boolean',
    ];
}
