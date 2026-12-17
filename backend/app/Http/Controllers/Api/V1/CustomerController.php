<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CustomColumnTable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCustomerAddressRequest;
use App\Http\Requests\Api\V1\StoreCustomerRequest;
use App\Http\Resources\CustomerAddressResource;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Services\CustomFields\CustomFieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomFieldService $customFields) {}

    public function index(Request $request): JsonResponse
    {
        $q = Customer::query()->with(['defaultAddress.zone'])->orderBy('customer_code');

        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->whereLike('customer_code', "%{$search}%")
                ->orWhereLike('name', "%{$search}%")
                ->orWhereLike('phone', "%{$search}%"));
        }
        if ($terms = $request->query('payment_terms')) {
            $q->where('payment_terms', $terms);
        }
        if ($zoneId = $request->query('zone_id')) {
            $q->whereHas('addresses', fn ($a) => $a->where('zone_id', $zoneId));
        }
        if ($request->query('active') !== null) {
            $q->where('active', filter_var($request->query('active'), FILTER_VALIDATE_BOOLEAN));
        }

        $perPage = min(100, max(1, (int) $request->query('per_page', 25)));

        return CustomerResource::collection($q->paginate($perPage))->response();
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = DB::transaction(function () use ($request) {
            $customer = Customer::create($this->customFields->apply(CustomColumnTable::CUSTOMERS, $request->validated()) + ['created_by' => $request->user()->id]);

            $addresses = $request->input('addresses');
            if (is_array($addresses)) {
                $request->validate([
                    'addresses' => ['array'],
                    'addresses.*.address_text' => ['required', 'string', 'max:1000'],
                    'addresses.*.branch_name' => ['nullable', 'string', 'max:255'],
                    'addresses.*.address_code' => ['nullable', 'string', 'max:50'],
                    'addresses.*.lat' => ['nullable', 'numeric', 'between:-90,90'],
                    'addresses.*.lng' => ['nullable', 'numeric', 'between:-180,180'],
                    'addresses.*.zone_id' => ['nullable', 'integer', 'exists:zones,id'],
                    'addresses.*.receiving_start' => ['nullable', 'date_format:H:i,H:i:s'],
                    'addresses.*.receiving_end' => ['nullable', 'date_format:H:i,H:i:s'],
                    'addresses.*.is_default' => ['nullable', 'boolean'],
                ]);
                $hasDefault = collect($addresses)->contains(fn ($a) => ! empty($a['is_default']));
                foreach ($addresses as $i => $address) {
                    $customer->addresses()->create($address + [
                        'is_default' => $i === 0 && ! $hasDefault ? true : ($address['is_default'] ?? false),
                        'created_by' => $request->user()->id,
                    ]);
                }
            }

            return $customer;
        });

        return response()->json(['data' => new CustomerResource($customer->load(['addresses.zone', 'defaultAddress.zone']))], 201);
    }

    public function show(Customer $customer): JsonResponse
    {
        return response()->json(['data' => new CustomerResource(
            $customer->load(['addresses.zone', 'defaultAddress.zone'])
        )]);
    }

    public function update(StoreCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer->update($this->customFields->apply(CustomColumnTable::CUSTOMERS, $request->validated(), $customer->custom_fields));

        return response()->json(['data' => new CustomerResource($customer->fresh()->load(['addresses.zone', 'defaultAddress.zone']))]);
    }

    public function destroy(Customer $customer): JsonResponse
    {
        $customer->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    // ---- Addresses -----------------------------------------------------------

    public function storeAddress(StoreCustomerAddressRequest $request, Customer $customer): JsonResponse
    {
        $address = DB::transaction(function () use ($request, $customer) {
            $data = $request->validated();
            if (! empty($data['is_default'])) {
                $customer->addresses()->where('is_default', true)->update(['is_default' => false]);
            } elseif ($customer->addresses()->where('is_default', true)->doesntExist()) {
                $data['is_default'] = true; // first address becomes the default
            }

            return $customer->addresses()->create($data + ['created_by' => $request->user()->id]);
        });

        return response()->json(['data' => new CustomerAddressResource($address->load('zone'))], 201);
    }

    public function updateAddress(StoreCustomerAddressRequest $request, Customer $customer, CustomerAddress $address): JsonResponse
    {
        abort_unless((int) $address->customer_id === $customer->id, 404);

        $updated = DB::transaction(function () use ($request, $customer, $address) {
            $data = $request->validated();
            if (! empty($data['is_default'])) {
                $customer->addresses()->where('is_default', true)
                    ->where('id', '!=', $address->id)->update(['is_default' => false]);
            }
            $address->update($data);

            return $address;
        });

        return response()->json(['data' => new CustomerAddressResource($updated->load('zone'))]);
    }

    public function destroyAddress(Customer $customer, CustomerAddress $address): JsonResponse
    {
        abort_unless((int) $address->customer_id === $customer->id, 404);
        $address->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
