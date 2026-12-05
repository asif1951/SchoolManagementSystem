<?php

namespace App\Models\Certificates;

use Illuminate\Database\Eloquent\Model;

class Issue extends Model
{
    protected $table = 'cert_issues';

    public const DELIVERY = ['pending' => 'Pending', 'ready' => 'Ready', 'delivered' => 'Delivered'];
    public const METHODS = ['hand' => 'By hand', 'post' => 'By post', 'courier' => 'Courier', 'email' => 'Email', 'online' => 'Online link'];

    protected $fillable = ['batch_id', 'type_id', 'number', 'audience', 'person_id', 'person_name', 'person_code', 'person_detail', 'data', 'issue_date', 'token',
        'link_enabled', 'delivery_status', 'delivery_method', 'delivered_to', 'delivered_at', 'print_count', 'last_printed_at', 'voided_at', 'void_reason'];

    protected $casts = ['data' => 'array', 'issue_date' => 'date', 'link_enabled' => 'boolean', 'delivered_at' => 'datetime', 'last_printed_at' => 'datetime', 'voided_at' => 'datetime'];

    public function batch()
    {
        return $this->belongsTo(Batch::class, 'batch_id');
    }

    public function type()
    {
        return $this->belongsTo(Type::class, 'type_id');
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class, 'issue_id')->orderByDesc('id');
    }
}
