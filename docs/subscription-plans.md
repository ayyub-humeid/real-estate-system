# Subscription Plans

Agreed on 2026-12-10. Prices are in US dollars, billed yearly.

**Status:** built into the system.

## Plans

| | Starter | Growth (recommended) | Unlimited | Custom |
|---|---|---|---|---|
| Price per year | $700 | $1,000 | $1,500 | Contact us |
| Projects | 2 | 20 | Unlimited | By agreement |
| Properties | 5 | 50 | Unlimited | By agreement |
| Units | 50 | 600 | Unlimited | By agreement |
| Users | 5 | 30 | Unlimited | By agreement |
| Employees | 5 | 40 | Unlimited | By agreement |
| Maintenance, expenses, rental requests | Yes | Yes | Yes | Yes |
| Data export | Yes | Yes | Yes | Yes |
| Construction tracking | No | Yes | Yes | By agreement |
| Due diligence and advanced reports | No | No | Yes | By agreement |
| Free trial | 30 days | 30 days | 30 days | By agreement |

- Only active projects count toward the project limit. Completed, closed and cancelled projects do not.
- **Custom** is for a company with special needs. The company contacts us, and the price and limits are agreed with them directly.

## How renewal works

- A platform admin uses **Record payment** (on Companies or Subscriptions): plan, months, amount, method and reference.
- Renewing adds the new period to the current end date, so paying early loses no days.
- The amount and months can be changed for a discount or a free month. The same reference is never recorded twice.
- Company admins are reminded 30, 7 and 1 days before the end date, and once more when it ends.
- After the end date there are 14 days of access with a warning, then access is blocked.
- A new company starts a 30-day free trial on the recommended plan.

The grace days and reminder days are in `config/subscriptions.php`. The 14 days and 30/7/1 were proposed defaults and can be changed.

## Open questions

- Can a company pay in parts, and if so, how long does each part cover? For now, record each part with the months it covers.
- PayPal or Visa can be added later. Payment is by bank transfer for now.

## Going live

```bash
php artisan migrate --force
php artisan db:seed --class=PlanAndSubscriptionSeeder --force
```

The scheduler must run (`php artisan schedule:run` every minute) for reminders and expiry.
