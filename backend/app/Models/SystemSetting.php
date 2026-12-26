<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value', 'group', 'is_secret', 'updated_by'];

    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();

        return $row === null ? $default : $row->decoded();
    }

    public static function put(string $key, mixed $value, string $group = 'general', bool $secret = false, ?int $userId = null): static
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);

        return static::query()->updateOrCreate(['key' => $key], [
            'value' => $secret ? Crypt::encryptString($json) : $json,
            'group' => $group,
            'is_secret' => $secret,
            'updated_by' => $userId,
        ]);
    }

    public function decoded(): mixed
    {
        if ($this->value === null) {
            return null;
        }

        $json = $this->is_secret ? Crypt::decryptString($this->value) : $this->value;

        return json_decode($json, true);
    }

    // Secret values never leave the server in an API response.
    public function toArray(): array
    {
        $array = parent::toArray();
        if ($this->is_secret) {
            $array['value'] = null;
        }

        return $array;
    }
}