<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Draw extends Model
{
    use HasFactory;
    protected $fillable = [
        'prize_id',  // nullable for multi-prize draws
        'quantity',
        'prize_category_id',
        'is_global', // true = undian grand prize (global), false = undian biasa per Samsat/wilayah
    ];

    public function prize()
    {
        return $this->belongsTo(Prize::class);
    }

    public function prize_category()
    {
        return $this->belongsTo(PrizeCategory::class);
    }

    public function winners()
    {
        // Sengaja tanpa ORDER BY: urutan pemenang mengikuti urutan tersimpan
        // (id auto-increment / urutan hasil undian). Penataan untuk tampilan
        // dilakukan di front-end — Grand Prize diurutkan berdasarkan hadiah,
        // undian biasa dikelompokkan per Samsat.
        return $this->hasMany(Winner::class);
    }
}
