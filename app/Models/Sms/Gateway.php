<?php

namespace App\Models\Sms;

use Illuminate\Database\Eloquent\Model;

class Gateway extends Model
{
    protected $table = 'sms_gateways';

    protected $guarded = [];

    /** the keys are stored encrypted and never leave the server: not in JSON, not in logs */
    protected $hidden = ['api_key', 'api_secret', 'webhook_token'];

    protected $casts = ['api_key' => 'encrypted', 'api_secret' => 'encrypted', 'is_active' => 'boolean', 'is_default' => 'boolean', 'balance' => 'float', 'price_per_segment' => 'float', 'balance_checked_at' => 'datetime'];

    /** what is safe to show a screen: no key, no secret, no token */
    public function safe(): array
    {
        return $this->only(['id', 'name', 'driver', 'api_url', 'http_method', 'body_format', 'auth', 'sender_id', 'params', 'success_path', 'success_values', 'id_path', 'error_path', 'balance_url', 'balance_path', 'status_url', 'status_path', 'dlr_id_field', 'dlr_status_field', 'delivered_values', 'failed_values', 'price_per_segment', 'rate_per_minute', 'is_active', 'is_default', 'balance'])
            + ['has_key' => filled($this->getRawOriginal('api_key')), 'has_secret' => filled($this->getRawOriginal('api_secret')), 'balance_checked_at' => $this->balance_checked_at?->timezone('Asia/Dhaka')->format('Y-m-d H:i')];
    }
}
