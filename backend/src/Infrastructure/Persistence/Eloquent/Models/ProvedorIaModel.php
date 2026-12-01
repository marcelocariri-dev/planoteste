<?php

namespace Src\Infrastructure\Persistence\Eloquent\Models;

use Illuminate\Database\Eloquent\Model;

class ProvedorIaModel extends Model
{
    protected $table = 'provedores_ia';

    protected $fillable = ['nome', 'tipo', 'modelo', 'api_key', 'base_url', 'ativo'];

    protected $casts = ['api_key' => 'encrypted', 'ativo' => 'boolean'];

    protected $hidden = ['api_key'];

    public function paraArray(): array
    {
        return [
            'id' => $this->id, 'nome' => $this->nome, 'tipo' => $this->tipo, 'modelo' => $this->modelo,
            'base_url' => $this->base_url, 'ativo' => $this->ativo, 'possui_chave' => $this->api_key !== null,
        ];
    }
}
