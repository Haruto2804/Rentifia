<?php

namespace App\Model;

final class Report
{
    private array $buildings = [];
    private array $totals = [];

    public function getBuildings(): array
    {
        return $this->buildings;
    }

    public function setBuildings(array $buildings): self
    {
        $this->buildings = $buildings;
        return $this;
    }

    public function getTotals(): array
    {
        return $this->totals;
    }

    public function setTotals(array $totals): self
    {
        $this->totals = $totals;
        return $this;
    }
}
