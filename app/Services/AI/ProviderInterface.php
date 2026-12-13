<?php
declare(strict_types=1);

namespace App\Services\AI;

interface ProviderInterface
{
    /**
     * @param array<int,array{role:string,content:string}> $messages
     * @return array{ok:bool,content:string,error:?string,status:int,raw:string}
     */
    public function chat(array $messages, array $options = []): array;

    public function name(): string;
}
