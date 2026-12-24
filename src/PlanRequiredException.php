<?php
declare(strict_types=1);

namespace FootballSoccerApi;

/** The endpoint exists; the plan behind this key does not reach it. */
final class PlanRequiredException extends ApiException
{
    public function yourPlan(): ?string
    {
        return $this->body['your_plan'] ?? null;
    }

    public function needsPlan(): ?string
    {
        return $this->body['needs_plan'] ?? null;
    }

    public function upgradeUrl(): ?string
    {
        return $this->body['upgrade_url'] ?? null;
    }
}
