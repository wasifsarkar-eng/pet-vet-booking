<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div id="pvb-app" class="pvb-app">
	<div class="pvb-header">
		<div class="pvb-badge">Pet Vet Booking</div>
		<h2 class="pvb-title">Book your pet's stay</h2>
		<p class="pvb-sub">A few quick steps and you're done</p>
	</div>

	<ol class="pvb-stepper" id="pvb-stepper">
		<li data-step="0">Animal & Date</li>
		<li data-step="1">Details</li>
		<li data-step="2">Extras</li>
		<li data-step="3">Food</li>
		<li data-step="4">Vaccines</li>
		<li data-step="5">Vet Details</li>
		<li data-step="6">Customer Details</li>
	</ol>

	<div class="pvb-card">
		<section class="pvb-step" data-step="0">
			<h3>Choose animals and check dates</h3>
			<p class="pvb-muted">Select the animals first, then check your dates against their availability</p>
			<div id="pvb-products" class="pvb-list pvb-list-first">Loading...</div>
			<div class="pvb-grid-2">
				<label>Check-in date<input type="date" id="pvb-checkin"></label>
				<label>Check-in time<input type="time" id="pvb-checkin-time"></label>
				<label>Check-out date<input type="date" id="pvb-checkout"></label>
				<label>Check-out time<input type="time" id="pvb-checkout-time"></label>
			</div>
			<button type="button" class="pvb-btn" id="pvb-check">Check availability</button>
			<div id="pvb-avail" class="pvb-alert" hidden></div>
		</section>

		<section class="pvb-step" data-step="1" hidden>
			<h3>Pet details</h3>
			<p class="pvb-muted">Add each pet's name, gender/status, and any care notes</p>
			<div id="pvb-names"></div>
		</section>

		<section class="pvb-step" data-step="2" hidden>
			<h3>Add extras</h3>
			<p class="pvb-muted">Each animal can have different extras based on the product settings</p>
			<div id="pvb-extras-tabs" class="pvb-tabs"></div>
			<div id="pvb-extras-body"></div>
		</section>

		<section class="pvb-step" data-step="3" hidden>
			<h3>Food preferences</h3>
			<p class="pvb-muted">Who provides the food for each pet?</p>
			<div id="pvb-food-tabs" class="pvb-tabs"></div>
			<div id="pvb-food-body"></div>
		</section>

		<section class="pvb-step" data-step="4" hidden>
			<h3>Vaccination history</h3>
			<p class="pvb-muted">Select each vaccine your pet has taken and add its expiry date</p>
			<div id="pvb-vax-tabs" class="pvb-tabs"></div>
			<div id="pvb-vax-body"></div>
		</section>

		<section class="pvb-step" data-step="5" hidden>
			<h3>Vet details</h3>
			<p class="pvb-muted">Add your veterinary contact information</p>
			<div class="pvb-grid-2">
				<label>Vet name<input type="text" id="pvb-vet-name" class="pvb-input" autocomplete="organization"></label>
				<label>Vet email address<input type="email" id="pvb-vet-email" class="pvb-input" autocomplete="email"></label>
				<label>Vet phone<input type="tel" id="pvb-vet-phone" class="pvb-input" autocomplete="tel"></label>
				<label>Vet phone 2<input type="tel" id="pvb-vet-phone-2" class="pvb-input" autocomplete="tel"></label>
			</div>
		</section>

		<section class="pvb-step" data-step="6" hidden>
			<h3>Customer details</h3>
			<p class="pvb-muted">Add contact and emergency information</p>
			<div class="pvb-grid-2">
				<label>Name<input type="text" id="pvb-customer-name" class="pvb-input" autocomplete="name"></label>
				<label>Email<input type="email" id="pvb-customer-email" class="pvb-input" autocomplete="email"></label>
				<label>Phone<input type="tel" id="pvb-customer-phone" class="pvb-input" autocomplete="tel"></label>
				<label>Alternate phone<input type="tel" id="pvb-customer-alt-phone" class="pvb-input" autocomplete="tel"></label>
				<label>Emergency phone number<input type="tel" id="pvb-customer-emergency-phone" class="pvb-input" autocomplete="tel"></label>
				<label>Address<textarea id="pvb-customer-address" class="pvb-input" rows="3" autocomplete="street-address"></textarea></label>
			</div>
		</section>
	</div>

	<div class="pvb-nav">
		<button type="button" class="pvb-btn pvb-btn-outline" id="pvb-back">Back</button>
		<div class="pvb-total" id="pvb-total"></div>
		<button type="button" class="pvb-btn" id="pvb-next">Continue</button>
	</div>

	<div id="pvb-toast" class="pvb-toast" hidden></div>
</div>
