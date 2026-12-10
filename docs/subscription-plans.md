# Subscription Plans

Agreed on 2026-12-10. Prices are in US dollars, billed yearly.

**Status:** agreed on paper. The system has not been changed to match yet.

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

## Renewal rules (proposed, not yet confirmed)

- One "Record payment & renew" action saves the amount, payment method and reference.
- Renewing adds the new period to the current end date, so paying early loses no days.
- The amount and period can be changed for a discount or a free month.
- The company is reminded 30, 7 and 1 days before expiry.
- After expiry there are 14 days of access with a warning, then access is blocked with renewal instructions.

## Open questions

- Payment is decided: for now a company contacts us and pays by transfer. PayPal or Visa can be added later.
- Can a company pay in parts, and if so, how long does each part cover?

## Work needed in the system

1. Update the plans to these names, prices, limits and features, billed yearly.
2. Add a "Recommended" mark on Growth.
3. Add the Custom plan as "Contact us", with no online checkout.
4. Build the "Record payment & renew" action, reminders and grace period.
5. Fix the existing problems:
   - A Stripe purchase can be recorded as two payments.
   - Renewing early through Stripe loses the remaining days.
   - An expired company keeps the status "active", so "Assign Plan" stays hidden.
