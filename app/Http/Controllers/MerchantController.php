<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Enums\ResponseStatus;
use App\Http\Resources\MerchantResource;
use App\Http\Requests\CreateMerchantRequest;

class MerchantController extends Controller
{

    public function create(CreateMerchantRequest $request) {

        $merchant = Merchant::create($request->validated());

        return $this->ok("Merchant created", new MerchantResource($merchant), 201);
    }

    public function show($merchant_uuid) {

        $merchant = Merchant::getMerchant($merchant_uuid);

        return $this->ok(ResponseStatus::SUCCESS, new MerchantResource($merchant));
    }

    public function rotateKeys() {

        return $this->ok(ResponseStatus::SUCCESS, []);

    }
}
