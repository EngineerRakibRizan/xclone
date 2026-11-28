<?php

namespace App\Ai\Text;

interface TextGenerator
{
    /**
     * @throws GenerationFailed when the provider errors or refuses
     */
    public function generate(GenerationRequest $request): GenerationResult;
}
