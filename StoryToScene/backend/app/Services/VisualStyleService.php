<?php

namespace App\Services;

use App\Models\VisualStyle;

class VisualStyleService 
{
    public function create(array $data): VisualStyle {
        return VisualStyle::create($data);
    }

    public function getAllVisualStyle()
    {
        return VisualStyle::all();
    }

    // public function update(VisualStyle $visualStyle, array $data): VisualStyle {
    //     $visualStyle->update($data);
    //     return $visualStyle->fresh();
    // }

    public function update(VisualStyle $visualStyle, array $data): VisualStyle {
        $visualStyle->update($data);
        return $visualStyle->refresh();
    }

    // public function delete(VisualStyle $visualStyle): void {
    //     $visualStyle->delete();
    // }

    public function delete(VisualStyle $visualStyle):bool 
    {
        return $visualStyle->delete();
    }
}