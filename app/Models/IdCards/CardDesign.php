<?php

namespace App\Models\IdCards;

use Illuminate\Database\Eloquent\Model;

class CardDesign extends Model
{
    protected $table = 'id_card_designs';

    public const TYPES = ['student' => 'Student', 'teacher' => 'Teacher', 'staff' => 'Staff'];

    protected $fillable = ['name', 'type', 'layout', 'is_default', 'created_by'];

    protected $casts = ['layout' => 'array', 'is_default' => 'boolean'];
}
