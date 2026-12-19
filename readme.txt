=== Pet Vet Booking ===
Contributors: wasifsarkar
Tags: woocommerce, booking, pet, vet, boarding
Requires at least: 6.0
Tested up to: 6.6
Stable tag: 2.4.0
License: GPLv2 or later

WooCommerce-powered hourly pet boarding and vet booking wizard with animal-first availability, product capacity, per-pet details, food preferences, vaccination history, and checkout/order metadata.

== Description ==

Pet Vet Booking adds a front-end hourly booking wizard for pet boarding, daycare, grooming, and vet-style appointment workflows. It uses WooCommerce products as bookable animal/service types, so the site owner can manage pricing, product images, descriptions, checkout, taxes, and payment gateways through WooCommerce.

Place the shortcode `[pet_vet_booking]` on any page to show the booking form.

= What the plugin does =

* Shows WooCommerce products marked as animal/service booking products.
* Lets customers choose animals first, set quantity directly on the animal card, then check availability for the selected date/time range.
* Blocks past check-in dates and times.
* Checks selected animals against product-level booking capacity and existing WooCommerce orders with overlapping booking times.
* Charges bookings per hour using the WooCommerce product regular price as the hourly rate.
* Supports per-pet name, gender/status, care notes, food preference, packed/sealed owner food confirmation, and vaccination records.
* Adds a WooCommerce admin area with calendar and list views for active pet bookings.
* Adds a product checkbox to separate animal/service booking products from normal store products.
* Adds booking items to the WooCommerce cart with product quantity equal to booked hours.
* Stores booking details as cart, checkout, and order line-item metadata for admin fulfillment.

= Booking flow =

1. Customer selects one or more animals/services and quantity for each.
2. Customer chooses check-in/check-out date and time.
3. Customer checks availability against the selected animals and quantities.
4. Customer enters per-pet details.
5. Customer adds food preferences, vaccination records, vet details, and customer contact details.
6. Customer reviews the booking and continues to WooCommerce checkout.

= Product setup =

1. Install and activate WooCommerce.
2. Install and activate this plugin. An `Animal` product category is created automatically.
3. Create WooCommerce products for animal/service types, such as Cat, Dog, Rabbit, Grooming, Daycare, or Boarding.
4. In the product General tab, enable `Animal booking product` for products that should appear in the booking wizard. Leave normal store products unchecked.
5. Assign those products to the `Animal` product category or tag if you want legacy/category fallback support.
6. Set the product regular price as the hourly price.
7. Add product booking capacity in the product General tab if space is limited. Leave blank for unlimited.
8. Optionally choose the animal type so the booking form can show matching predefined vaccines.
9. Optionally add a product attribute named `species` to override the displayed species label.
10. Create a page and add shortcode `[pet_vet_booking]`.

= Admin booking area =

Go to WooCommerce > Pet Bookings to manage bookings. The Calendar view gives a month-by-month operations board, while the List view shows customer, pet, hourly stay, care, vaccination, vet, and order status details in a scannable table. Use month, order status, and search filters to quickly find bookings.

= Availability rules =

Availability is based on product-level capacity and existing WooCommerce orders. Orders with these statuses block capacity: pending, processing, on-hold, and completed. Cancelled, failed, and refunded orders do not block availability.

If product booking capacity is blank, that product is treated as unlimited for date/time availability. If capacity is set to `1`, one overlapping booking blocks that product for the selected time range.

== Changelog ==

= 2.4.0 =
* Changed booking pricing to per-hour.
* Removed add-on service selections from the frontend, product editor, cart pricing, and order metadata.
* Updated checkout quantities so WooCommerce line-item quantity matches booked hours.

= 1.9.6 =
* Hardened frontend CSS against theme conflicts by fully scoping form, button, card, and layout styles under the booking wrapper.

= 1.9.5 =
* Moved admin dashboard CSS into a dedicated asset.
* Added booking month navigation, status filtering, and search filtering.
* Filtered list and calendar views to the selected month.

= 1.9.4 =
* Declared WooCommerce HPOS/custom order table compatibility.
* Added WooCommerce > Pet Bookings admin area with calendar and list views.
* Added product-level `Animal booking product` checkbox to separate booking products from normal store products.

= 1.9.3 =
* Fixed encoded WooCommerce price display.
* Moved quantity controls into the first animal card step.
* Removed the separate quantity step.
* Expanded plugin documentation.

= 1.9.2 =
* Combined animal selection and date availability into the first step, with animals selected before checking dates.

= 1.9.1 =
* Blocked past check-in dates/times and added date-range product capacity checks against existing bookings.

= 1.9.0 =
* Added product booking capacity, check-in/check-out times, pet gender/status, care notes, and backend validation for bookings.

= 1.0.0 =
* Initial release.
