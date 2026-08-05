<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\License;
use App\Models\Module;
use App\Models\Plan;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 3).'/vendor/autoload.php';
$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$seed = hash(
    'sha256',
    'decor-office-real-http-contract-signing-key',
    true,
);
$keyPair = sodium_crypto_sign_seed_keypair($seed);
$privatePath = storage_path('app/private/contract-signing/private.key');
$publicPath = storage_path('app/private/contract-signing/public.key');

if (! is_dir(dirname($privatePath))) {
    mkdir(dirname($privatePath), 0700, true);
}

file_put_contents(
    $privatePath,
    base64_encode(sodium_crypto_sign_secretkey($keyPair)),
);
file_put_contents(
    $publicPath,
    base64_encode(sodium_crypto_sign_publickey($keyPair)),
);

$customer = Customer::query()->updateOrCreate(
    ['customer_code' => 'CUS-REAL-HTTP-V2'],
    [
        'name' => 'Real HTTP V2 Contract Customer',
        'status' => Customer::STATUS_ACTIVE,
    ],
);
$product = Product::query()->updateOrCreate(
    ['code' => 'decor-office'],
    [
        'name_ar' => 'Decor Office',
        'name_en' => 'Decor Office',
        'is_active' => true,
    ],
);
$plan = Plan::query()->updateOrCreate(
    [
        'product_id' => $product->id,
        'code' => 'contract-v2',
    ],
    [
        'name_ar' => 'Contract V2',
        'name_en' => 'Contract V2',
        'default_max_users' => 10,
        'is_custom' => false,
        'is_active' => true,
    ],
);
$module = Module::query()->updateOrCreate(
    [
        'product_id' => $product->id,
        'code' => 'projects',
    ],
    [
        'name_ar' => 'Projects',
        'sort_order' => 1,
        'is_active' => true,
    ],
);
$plan->modules()->syncWithoutDetaching([$module->id]);
$license = License::query()->updateOrCreate(
    ['license_id' => '60000000-0000-4000-8000-000000000006'],
    [
        'customer_id' => $customer->id,
        'product_id' => $product->id,
        'plan_id' => $plan->id,
        'license_model' => License::MODEL_SUBSCRIPTION,
        'status' => License::STATUS_ACTIVE,
        'max_users' => 10,
        'max_installations' => 1,
        'starts_at' => now()->subDay(),
        'expires_at' => now()->addYear(),
    ],
);
$license->modules()->syncWithoutDetaching([$module->id]);

fwrite(STDOUT, "Synthetic v2 contract license seeded.\n");
