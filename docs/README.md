# Project goal

## In one sentence

We want to collect the orders from **all our social media** in one place, know **which ad brought each order**, and report it
back to the platform that showed the ad.

## The problem

We pay for ads on social media, such as Facebook, Instagram and TikTok. A customer sees an ad, sends us a message or calls
us, and places an order.

The platform knows who clicked the ad, but it doesn't know who ordered, because the order happens in a chat or on the phone.
Orders are also spread over many apps. So we can't clearly see which platform and which ads bring orders, and which ones
waste money.

## The solution

This project brings the orders together and connects each one to its ad. For a chat order, it works like this:

1. A customer clicks our ad on social media and sends us a message.
2. We save which ad they came from.
3. We talk with the customer, and they place an order.
4. We send them **"আপনার অর্ডারটা কনফার্ম করা হলো"** ("your order is confirmed").
5. The system sees this message and knows there is an order.
6. It finds the ad the customer came from.
7. It tells the platform that showed the ad: "this customer placed an order".

Staff don't need to do anything extra. They only need to send the confirmation message with exactly these words.

## Example

> Rahim sees our **Winter Sale** ad on Facebook on Monday and sends us a message.
> On Wednesday he orders, and we send him the confirmation message.
> The system records one order for the **Winter Sale** ad and reports it to Facebook.

## What we get

- All social media orders are recorded in one place.
- We can see which platforms and which ads bring real orders.
- We can spend more on good ads and stop bad ones.
- Each platform gets order data, which can help it show our ads to people who are likely to buy.

## Where orders come from

We build this step by step, one source at a time.

| Source | How the order is recorded | Status |
|---|---|---|
| Facebook Messenger | Automatically, from the confirmation message | Designed, built first |
| WhatsApp | Automatically, from the confirmation message | Designed, built later |
| Phone call | Staff type it in, with the campaign it came from | Designed, built later |
| Instagram messages | Automatically, if Instagram allows it | Idea, needs research |
| TikTok messages | Automatically, if TikTok allows it | Idea, needs research |
| Other social media | Depends on the platform. If it can't be automatic, staff can type the order in | Idea, needs research |

Every platform has its own rules about what it shares with us, so some may give less ad information than others.
Each new platform can be added as its own module, without changing the others.

## What it does not do

- It doesn't reply to customers by itself.
- It doesn't find orders from before it was connected.
- It doesn't know the order amount from chat messages yet.
- It can't find the ad if the customer didn't come from one. That order is still counted, as "organic".

## Words to know

| Word | Meaning |
|---|---|
| **Platform** | A social media app where we show ads or get orders, such as Facebook or TikTok |
| **Pixel** (or dataset) | The place in an ad platform that receives our order data |
| **Webhook** | How a platform tells our system that something happened in a chat |
| **Conversions API** | How our system tells Facebook about an order. Other platforms have something similar |
| **Organic** | An order that didn't come from an ad |

## Read more

- [MESSENGER.md](modules/MESSENGER.md): technical design of the Messenger module
- [ARCHITECTURE.md](ARCHITECTURE.md): technical design of the whole system
