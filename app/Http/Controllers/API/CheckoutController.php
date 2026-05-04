<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Stripe\Stripe;
use Stripe\Checkout\Session;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Mail\WelcomeMail;

class CheckoutController extends Controller
{
    public function createSession(Request $request)
    {
        Stripe::setApiKey(env('STRIPE_KEY'));

        $serviceSlug = $request->input('service_slug');
        $tier = $request->input('tier', 'basic');
        $mode = $request->input('mode', 'subscription'); // payment or subscription

        // Fetch service from Supabase
        $supabase = Http::withHeaders([
            'apikey' => env('SUPABASE_SERVICE_ROLE_KEY'),
            'Authorization' => 'Bearer ' . env('SUPABASE_SERVICE_ROLE_KEY'),
        ])->baseUrl(env('SUPABASE_URL') . '/rest/v1');

        $service = $supabase->get("services?slug=eq.{$serviceSlug}&select=*")->json()[0] ?? null;

        if (!$service) {
            return response()->json(['error' => 'Service not found'], 404);
        }

        $priceData = $service['pricing'][$tier] ?? null;
        if (!$priceData) {
            return response()->json(['error' => 'Invalid tier'], 400);
        }

        $checkoutSession = Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price' => $priceData['stripe_price_id'],
                'quantity' => 1,
            ]],
            'mode' => $mode,
            'success_url' => env('NEXTJS_URL', 'http://localhost:3000') . '/checkout/success?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => env('NEXTJS_URL', 'http://localhost:3000') . '/services',
            'metadata' => [
                'service_slug' => $serviceSlug,
                'tier' => $tier,
                'mode' => $mode,
            ],
        ]);

        return response()->json(['url' => $checkoutSession->url]);
    }

    public function webhook(Request $request)
    {
        Stripe::setApiKey(env('STRIPE_KEY'));
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        try {
            $event = \Stripe\Webhook::constructEvent(
                $payload, $sigHeader, env('STRIPE_WEBHOOK_SECRET')
            );
        } catch (\Exception $e) {
            return response()->json(['error' => 'Webhook signature failed'], 400);
        }

        if ($event->type === 'checkout.session.completed') {
            $session = $event->data->object;

            $supabaseUrl = env('SUPABASE_URL') . '/rest/v1';
            $headers = [
                'apikey' => env('SUPABASE_SERVICE_ROLE_KEY'),
                'Authorization' => 'Bearer ' . env('SUPABASE_SERVICE_ROLE_KEY'),
                'Content-Type' => 'application/json',
                'Prefer' => 'return=minimal',
            ];

            // Create or update client
            $clientData = [
                'stripe_customer_id' => $session->customer,
                'company_name' => $session->customer_details->name ?? 'New Client',
            ];

            // Upsert client
            Http::withHeaders($headers)
                ->post("{$supabaseUrl}/clients", $clientData);

            // Create order record
            $orderData = [
                'stripe_session_id' => $session->id,
                'status' => 'paid',
                'amount' => $session->amount_total,
                'currency' => $session->currency,
                'mode' => $session->mode,
            ];
            Http::withHeaders($headers)->post("{$supabaseUrl}/orders", $orderData);

            // If subscription, create subscription record
            if ($session->mode === 'subscription') {
                // You can fetch full subscription details if needed
                Http::withHeaders($headers)->post("{$supabaseUrl}/subscriptions", [
                    'stripe_subscription_id' => $session->subscription,
                    'status' => 'active',
                ]);
            }

            // Send welcome email
            Mail::to($session->customer_details->email)
                ->send(new WelcomeMail($session));
        }

        return response()->json(['status' => 'success']);
    }
}