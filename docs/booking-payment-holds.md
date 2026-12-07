# Booking payment holds

SoloPark authorizes Canadian-dollar card payments with Stripe manual capture. A host can approve or decline from the signed link sent to the listing’s contact number or the host’s account email. Each decision applies to the entire reservation, including all sessions of a recurring booking.

## Deployment

- Apply the database migrations and rebuild the frontend.
- Run Laravel’s scheduler every minute using `php artisan schedule:run` on the server. The `bookings:reconcile` command releases expired holds, reconciles interrupted payment operations, and retries undelivered notifications.
- For immediate Stripe updates when drivers leave checkout, send `payment_intent.amount_capturable_updated`, `payment_intent.canceled`, and `payment_intent.succeeded` events to `/webhooks/stripe/bookings`. Set `STRIPE_BOOKING_WEBHOOK_SECRET` to the endpoint’s signing secret. The scheduler can also find authorized transactions without this webhook.
- Enable transactional SMS in Brevo and set `BREVO_SMS_SENDER` to the sender approved for the destination. The app includes a signed callback URL on each SMS so Brevo can report delivery failure. Use a public HTTPS app URL in production so the callback and host links are reachable.
- `PARKING_HOST_RESPONSE_MINUTES` defaults to 15 minutes. The deadline also ends when the first parking session starts.

## Testing SMS locally from India

In the local `.env`, set `BREVO_LOCAL_SMS_RECIPIENT` to your own mobile number in `+91` format and `BREVO_LOCAL_SMS_SENDER` to your Brevo sender ID for India. Reload Laravel’s configuration if it is cached. Local host confirmation texts will go to that number. For a localhost checkout, open the SMS link on the computer running SoloPark. A phone needs a reachable app URL to open it directly.

Run `php artisan schedule:work` with the same local database and app URL as the checkout server. The scheduler checks Brevo’s SMS delivery reports so an undeliverable text can fall back to the host’s account email even when the app runs on localhost.
