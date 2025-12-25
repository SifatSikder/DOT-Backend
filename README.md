# RaiDOT

If we want to backup mongodb database

1. extract the mongo database in a folder (eg: F:\D-Ready\Raidot\mot4ai)
2. Download the mongodb database tools (from https://www.mongodb.com/try/download/database-tools)
3. Extract the .zip to a directory (e.g., C:\mongodb-database-tools)
4. Add the bin folder to your system PATH (C:\mongodb-database-tools\bin)
5. Open terminal and do this 'mongorestore --db mot4ai F:\D-Ready\Raidot\mot4ai'
6. To make a backup of your database: 'mongodump --db=mot4ai --out=F:\D-Ready\Raidot'

## Testing subscription using clock of stripe (Commands)
1. Clock Creation
curl https://api.stripe.com/v1/test_helpers/test_clocks -u YOUR_STRIPE_TEST_KEY: -d frozen_time=$(date +%s) -d name="RaiDOT Test Clock for User"
ClockId: YOUR_CLOCK_ID
2. Customer creation
curl https://api.stripe.com/v1/customers -u YOUR_STRIPE_TEST_KEY: -d email="your_email@example.com" -d name="Your Name" -d test_clock=YOUR_CLOCK_ID
CustomerId: YOUR_CUSTOMER_ID
3. Payment method creation
curl https://api.stripe.com/v1/payment_methods -u YOUR_STRIPE_TEST_KEY: -d type=card -d "card[token]=tok_visa"
PaymentMethodId: YOUR_PAYMENT_METHOD_ID
4. Payment method connection with customer
curl -X POST https://api.stripe.com/v1/payment_methods/YOUR_PAYMENT_METHOD_ID/attach -u YOUR_STRIPE_TEST_KEY: -d customer=YOUR_CUSTOMER_ID
5. Set payment method as default
curl https://api.stripe.com/v1/customers/YOUR_CUSTOMER_ID -u YOUR_STRIPE_TEST_KEY: -d "invoice_settings[default_payment_method]"=YOUR_PAYMENT_METHOD_ID

6. In frontend, do this localStorage.setItem('StripeTestCustomerId', 'YOUR_CUSTOMER_ID')
7. FUTURE=$(date -v+32d +%s); echo $FUTURE
8. Clock advancement
curl -X POST https://api.stripe.com/v1/test_helpers/test_clocks/YOUR_CLOCK_ID/advance -u YOUR_STRIPE_TEST_KEY: -d frozen_time=$FUTURE
