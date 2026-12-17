(function(){
  'use strict';

  const $ = (s,r=document)=>r.querySelector(s);
  const $$ = (s,r=document)=>Array.from(r.querySelectorAll(s));
  const GENDERS = ['Male','Female','Spayed','Neutered'];

  const state = {
    step: 0,
    checkIn: '',
    checkInTime: '',
    checkOut: '',
    checkOutTime: '',
    available: null,
    products: [],
    selectedIds: [],
    quantities: {},
    pets: [],
    activePet: 0,
    vet: {
      name: '',
      email: '',
      phone: '',
      phone2: '',
    },
    customer: {
      name: '',
      email: '',
      phone: '',
      alternate_phone: '',
      emergency_phone: '',
      address: '',
    },
  };

  function toast(msg, err){
    const el = $('#pvb-toast');
    el.textContent = msg;
    el.hidden = false;
    el.style.background = err ? '#991b1b' : '#0f172a';
    clearTimeout(toast._t);
    toast._t = setTimeout(()=>{ el.hidden = true; }, 2500);
  }

  function ajax(action, data){
    const body = new FormData();
    body.append('action', action);
    body.append('nonce', PVB.nonce);
    Object.entries(data || {}).forEach(([k,v])=>body.append(k,v));
    return fetch(PVB.ajaxUrl,{method:'POST',body,credentials:'same-origin'}).then(r=>r.json());
  }

  function bookingStart(){
    if(!state.checkIn || !state.checkInTime) return null;
    return new Date(`${state.checkIn}T${state.checkInTime}`);
  }

  function bookingEnd(){
    if(!state.checkOut || !state.checkOutTime) return null;
    return new Date(`${state.checkOut}T${state.checkOutTime}`);
  }

  function nights(){
    const start = bookingStart();
    const end = bookingEnd();
    if(!start || !end || end <= start) return 0;
    return Math.max(1, Math.ceil((end - start) / 86400000));
  }

  function getProduct(id){
    return state.products.find(x=>x.id === id);
  }

  function getExtra(productId, extraId){
    const product = getProduct(productId);
    return product && Array.isArray(product.extras) ? product.extras.find(x=>x.id === extraId) : null;
  }

  function money(amount){
    return `$${Number(amount || 0).toFixed(2)}`;
  }

  function totalPrice(){
    let total = 0;
    const stayNights = nights();
    if(state.pets.length){
      state.pets.forEach(pet=>{
        const product = getProduct(pet.productId);
        if(product) total += Number(product.price || 0) * stayNights;
        pet.extras.forEach(extraId=>{
          const extra = getExtra(pet.productId, extraId);
          if(extra) total += Number(extra.price || 0);
        });
      });
      return total;
    }
    state.selectedIds.forEach(productId=>{
      const product = getProduct(productId);
      if(product) total += Number(product.price || 0) * stayNights * (state.quantities[productId] || 1);
    });
    return total;
  }

  function escapeHtml(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g,c=>({
      '&':'&amp;',
      '<':'&lt;',
      '>':'&gt;',
      '"':'&quot;',
      "'":'&#39;'
    }[c]));
  }

  function resetAvailability(){
    state.available = null;
    state.pets = [];
    state.products = state.products.map(product=>{
      const availability = product.availability || {};
      return availability.message === 'This animal is out of stock.'
        ? product
        : {...product, availability: {available: true}};
    });
    const alert = $('#pvb-avail');
    if(alert) alert.hidden = true;
    if(state.products.length) renderProducts();
  }

  function localDateValue(date){
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
  }

  function localTimeValue(date){
    return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
  }

  function openPicker(el){
    if(!el) return;
    el.focus({preventScroll:true});
    if(typeof el.showPicker === 'function'){
      try {
        el.showPicker();
      } catch(e) {}
    }
  }

  function updateDateTimeLimits(){
    const now = new Date();
    const today = localDateValue(now);
    const checkIn = $('#pvb-checkin');
    const checkOut = $('#pvb-checkout');
    const checkInTime = $('#pvb-checkin-time');

    checkIn.min = today;
    checkOut.min = state.checkIn || today;
    checkInTime.min = state.checkIn === today ? localTimeValue(now) : '';
  }

  function renderStepper(){
    $$('#pvb-stepper li').forEach(li=>{
      const s = Number(li.dataset.step);
      li.classList.toggle('done', s < state.step);
      li.classList.toggle('active', s === state.step);
    });
  }

  function showStep(){
    $$('.pvb-step').forEach(el=>el.hidden = Number(el.dataset.step) !== state.step);
    renderStepper();
    $('#pvb-back').disabled = state.step === 0;
    $('#pvb-next').textContent = state.step === 6 ? 'Checkout' : 'Continue';
    const stayNights = nights();
    $('#pvb-total').textContent = (stayNights > 0 && (state.pets.length || state.selectedIds.length))
      ? `${stayNights} night${stayNights > 1 ? 's' : ''} / ${money(totalPrice())}`
      : '';
  }

  function loadProducts(){
    const el = $('#pvb-products');
    el.textContent = 'Loading...';
    ajax('pvb_get_products',{
      check_in: state.checkIn,
      check_in_time: state.checkInTime,
      check_out: state.checkOut,
      check_out_time: state.checkOutTime
    }).then(res=>{
      if(!res.success){
        el.textContent = 'Failed to load animals';
        return;
      }
      state.products = res.data.products || [];
      if(state.products.length === 0){
        el.innerHTML = '<div class="pvb-alert err">No animal products found. Please add WooCommerce products to the "animal" category.</div>';
        return;
      }
      renderProducts();
    }).catch(()=>{
      el.textContent = 'Failed to load animals';
    });
  }

  function renderProducts(){
    const el = $('#pvb-products');
    el.innerHTML = '';
    state.products.forEach(product=>{
      const active = state.selectedIds.includes(product.id);
      const extrasCount = Array.isArray(product.extras) ? product.extras.length : 0;
      const availability = product.availability || {};
      const available = availability.available !== false;
      const availabilityLabel = state.available === true
        ? (availability.message || (availability.remaining != null ? `${availability.remaining} spot(s) left` : 'Available for selected time'))
        : (availability.available === false ? availability.message : 'Select animal, then check dates');
      const remaining = availability.remaining != null ? Number(availability.remaining) : null;
      const maxQty = remaining == null ? 10 : Math.max(1, Math.min(10, remaining));
      if((state.quantities[product.id] || 1) > maxQty) state.quantities[product.id] = maxQty;
      const qty = state.quantities[product.id] || 1;
      const card = document.createElement('div');
      card.className = 'pvb-prod' + (active ? ' active' : '') + (!available ? ' disabled' : '');
      card.tabIndex = !available && !active ? -1 : 0;
      card.innerHTML = `<img src="${escapeHtml(product.image)}" alt="">
        <div class="pvb-prod-info">
          <div class="pvb-prod-name">${escapeHtml(product.name)}</div>
          <div class="pvb-prod-desc">${escapeHtml(product.species)} / ${escapeHtml(product.description || '')}</div>
          <div class="pvb-prod-extra">${extrasCount ? `${extrasCount} optional extra${extrasCount > 1 ? 's' : ''}` : 'No optional extras configured'}</div>
          <div class="pvb-prod-stock ${available ? '' : 'err'}">${escapeHtml(availabilityLabel)}</div>
        </div>
        <div class="pvb-prod-side">
          <div class="pvb-prod-price">${escapeHtml(product.price_html || money(product.price))}/night</div>
          <div class="pvb-prod-qty ${active ? '' : 'is-hidden'}" aria-label="Quantity">
            <button type="button" data-d="-1">-</button>
            <span>${qty}</span>
            <button type="button" data-d="1">+</button>
          </div>
        </div>`;
      const toggle = ()=>{
        if(!available && !active) return;
        if(active){
          state.selectedIds = state.selectedIds.filter(x=>x !== product.id);
        } else {
          state.selectedIds.push(product.id);
          state.quantities[product.id] = state.quantities[product.id] || 1;
        }
        resetAvailability();
      };
      card.onclick = toggle;
      card.onkeydown = e=>{
        if(e.key === 'Enter' || e.key === ' '){
          e.preventDefault();
          toggle();
        }
      };
      card.querySelectorAll('.pvb-prod-qty button').forEach(button=>{
        button.onclick = e=>{
          e.stopPropagation();
          if(!active) return;
          state.quantities[product.id] = Math.max(1, Math.min(maxQty, qty + Number(button.dataset.d)));
          resetAvailability();
          showStep();
        };
      });
      el.appendChild(card);
    });
  }

  function buildPets(){
    const list = [];
    state.selectedIds.forEach(productId=>{
      const product = getProduct(productId);
      if(!product) return;
      const qty = state.quantities[productId] || 1;
      const allowedExtraIds = Array.isArray(product.extras) ? product.extras.map(x=>x.id) : [];

      for(let i = 1; i <= qty; i++){
        const id = `${productId}-${i}`;
        const existing = state.pets.find(x=>x.id === id);
        list.push(existing ? {
          ...existing,
          extras: existing.extras.filter(extraId=>allowedExtraIds.includes(extraId))
        } : {
          id,
          productId,
          species: product.species,
          label: `${product.species} ${i}`,
          name: '',
          gender: '',
          extras: [],
          food_provider: '',
          food_packed_sealed: false,
          vaccinations: [{name:'',expiry:''}],
          care_notes: ''
        });
      }
    });
    state.pets = list;
    state.activePet = 0;
  }

  function renderNames(){
    const el = $('#pvb-names');
    el.innerHTML = '';
    state.pets.forEach((pet,index)=>{
      const row = document.createElement('div');
      row.className = 'pvb-pet-detail';
      row.innerHTML = `<label>${escapeHtml(pet.label)}
          <input type="text" class="pvb-input" data-field="name" placeholder="Name of ${escapeHtml(pet.label.toLowerCase())}" value="${escapeHtml(pet.name)}">
        </label>
        <label>Gender/status
          <select class="pvb-input" data-field="gender">
            <option value="">Select</option>
            ${GENDERS.map(g=>`<option value="${g}" ${pet.gender === g ? 'selected' : ''}>${g}</option>`).join('')}
          </select>
        </label>
        <label>Care notes
          <textarea class="pvb-input" data-field="care_notes" rows="3" placeholder="Medication, allergies, temperament, feeding notes">${escapeHtml(pet.care_notes)}</textarea>
        </label>`;
      row.querySelector('[data-field="name"]').oninput = e=>{ state.pets[index].name = e.target.value; };
      row.querySelector('[data-field="gender"]').onchange = e=>{ state.pets[index].gender = e.target.value; };
      row.querySelector('[data-field="care_notes"]').oninput = e=>{ state.pets[index].care_notes = e.target.value; };
      el.appendChild(row);
    });
  }

  function renderTabs(containerId){
    const el = $(containerId);
    el.innerHTML = '';
    state.pets.forEach((pet,index)=>{
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'pvb-tab' + (index === state.activePet ? ' active' : '');
      button.textContent = pet.name || pet.label;
      button.onclick = ()=>{
        state.activePet = index;
        renderAt(state.step);
      };
      el.appendChild(button);
    });
  }

  function renderExtras(){
    renderTabs('#pvb-extras-tabs');
    const body = $('#pvb-extras-body');
    body.innerHTML = '';
    const pet = state.pets[state.activePet];
    if(!pet) return;

    const product = getProduct(pet.productId);
    const extras = product && Array.isArray(product.extras) ? product.extras : [];
    if(extras.length === 0){
      body.innerHTML = '<div class="pvb-alert">No optional extras are configured for this animal.</div>';
      return;
    }

    extras.forEach(extra=>{
      const checked = pet.extras.includes(extra.id);
      const row = document.createElement('div');
      row.className = 'pvb-check-row' + (checked ? ' active' : '');
      row.innerHTML = `<label><input type="checkbox" ${checked ? 'checked' : ''}><span><strong>${escapeHtml(extra.name)}</strong>${extra.details ? `<small>${escapeHtml(extra.details)}</small>` : ''}</span></label><span>+${money(extra.price)}</span>`;
      row.querySelector('input').onchange = e=>{
        if(e.target.checked){
          pet.extras.push(extra.id);
        } else {
          pet.extras = pet.extras.filter(x=>x !== extra.id);
        }
        renderExtras();
        showStep();
      };
      body.appendChild(row);
    });
  }

  function renderFood(){
    renderTabs('#pvb-food-tabs');
    const body = $('#pvb-food-body');
    body.innerHTML = '';
    const pet = state.pets[state.activePet];
    if(!pet) return;

    const opts = [
      {v:'company',title:'Company provided food',desc:'We will provide food during the stay'},
      {v:'owner',title:'I will provide the food',desc:"You bring your pet's own food"},
    ];

    opts.forEach(option=>{
      const active = pet.food_provider === option.v;
      const wrapper = document.createElement('div');
      wrapper.className = 'pvb-radio' + (active ? ' active' : '');
      const sealed = option.v === 'owner' && active
        ? `<div class="pvb-sealed"><input type="checkbox" class="pvb-sealed-input" ${pet.food_packed_sealed ? 'checked' : ''}><label>I confirm the food will be delivered <strong>packed and sealed</strong></label></div>`
        : '';
      wrapper.innerHTML = `<input type="radio" name="pvb-food-${pet.id}" ${active ? 'checked' : ''} style="margin-right:8px">
        <span class="pvb-radio-title">${option.title}</span>
        <div class="pvb-radio-desc">${option.desc}</div>
        ${sealed}`;
      const radio = wrapper.querySelector('input[type=radio]');
      const selectOption = ()=>{
        pet.food_provider = option.v;
        if(option.v !== 'owner') pet.food_packed_sealed = false;
        renderFood();
      };
      radio.onchange = selectOption;
      wrapper.onclick = e=>{
        if(e.target.classList.contains('pvb-sealed-input')) return;
        if(pet.food_provider !== option.v) selectOption();
      };
      const sealedInput = wrapper.querySelector('.pvb-sealed-input');
      if(sealedInput){
        sealedInput.onchange = e=>{ pet.food_packed_sealed = e.target.checked; };
        sealedInput.closest('.pvb-sealed').onclick = e=>e.stopPropagation();
      }
      body.appendChild(wrapper);
    });
  }

  function renderVax(){
    renderTabs('#pvb-vax-tabs');
    const body = $('#pvb-vax-body');
    body.innerHTML = '';
    const pet = state.pets[state.activePet];
    if(!pet) return;
    const product = getProduct(pet.productId);
    const vaccines = product && Array.isArray(product.vaccines) ? product.vaccines : [];

    if(vaccines.length === 0){
      body.innerHTML = '<div class="pvb-alert err">No vaccine options are configured for this animal yet.</div>';
      return;
    }

    pet.vaccinations.forEach((vaccine,index)=>{
      if(vaccine.name && !vaccines.includes(vaccine.name)) vaccine.name = '';
      const row = document.createElement('div');
      row.className = 'pvb-vax-row';
      row.innerHTML = `<div><label>Vaccine</label><select class="pvb-input">
          <option value="">Select vaccine</option>
          ${vaccines.map(name=>`<option value="${escapeHtml(name)}" ${vaccine.name === name ? 'selected' : ''}>${escapeHtml(name)}</option>`).join('')}
        </select></div>
        <div><label>Expiry date</label><input type="date" class="pvb-input" value="${escapeHtml(vaccine.expiry)}"></div>
        <button type="button" class="pvb-btn-ghost" ${pet.vaccinations.length === 1 ? 'disabled' : ''}>Remove</button>`;
      const nameInput = row.querySelector('select');
      const expiryInput = row.querySelector('input');
      nameInput.onchange = e=>{ vaccine.name = e.target.value; };
      expiryInput.oninput = e=>{ vaccine.expiry = e.target.value; };
      row.querySelector('button').onclick = ()=>{
        pet.vaccinations.splice(index, 1);
        renderVax();
      };
      body.appendChild(row);
    });

    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'pvb-btn pvb-btn-outline';
    add.textContent = '+ Add vaccine';
    add.onclick = ()=>{
      pet.vaccinations.push({name:'',expiry:''});
      renderVax();
    };
    body.appendChild(add);
  }

  function bindContactField(id, group, key){
    const el = $(id);
    if(!el) return;
    el.value = state[group][key] || '';
    el.oninput = e=>{ state[group][key] = e.target.value; };
  }

  function renderVet(){
    bindContactField('#pvb-vet-name', 'vet', 'name');
    bindContactField('#pvb-vet-email', 'vet', 'email');
    bindContactField('#pvb-vet-phone', 'vet', 'phone');
    bindContactField('#pvb-vet-phone-2', 'vet', 'phone2');
  }

  function renderCustomer(){
    bindContactField('#pvb-customer-name', 'customer', 'name');
    bindContactField('#pvb-customer-email', 'customer', 'email');
    bindContactField('#pvb-customer-phone', 'customer', 'phone');
    bindContactField('#pvb-customer-alt-phone', 'customer', 'alternate_phone');
    bindContactField('#pvb-customer-emergency-phone', 'customer', 'emergency_phone');
    bindContactField('#pvb-customer-address', 'customer', 'address');
  }

  function renderAt(step){
    if(step === 0 && state.products.length === 0) loadProducts();
    if(step === 1) renderNames();
    if(step === 2) renderExtras();
    if(step === 3) renderFood();
    if(step === 4) renderVax();
    if(step === 5) renderVet();
    if(step === 6) renderCustomer();
    showStep();
  }

  function validEmail(email){
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
  }

  function validateStep(){
    if(state.step === 0 && state.selectedIds.length === 0){
      toast('Select at least one animal', true);
      return false;
    }
    if(state.step === 0 && state.available !== true){
      toast('Check availability for the selected animal and dates', true);
      return false;
    }
    if(state.step === 0){
      const unavailable = state.products.find(product=>state.selectedIds.includes(product.id) && product.availability && product.availability.available === false);
      if(unavailable){
        toast(`${unavailable.name} is unavailable for this time`, true);
        return false;
      }
      const overLimit = state.products.find(product=>{
        if(!state.selectedIds.includes(product.id) || !product.availability || product.availability.remaining == null) return false;
        return (state.quantities[product.id] || 1) > Number(product.availability.remaining);
      });
      if(overLimit){
        toast(`${overLimit.name} only has ${overLimit.availability.remaining} spot(s) available`, true);
        return false;
      }
      buildPets();
    }
    if(state.step === 1){
      const bad = state.pets.find(p=>!p.name.trim() || !p.gender);
      if(bad){
        toast(`Complete name and gender/status for ${bad.label}`, true);
        return false;
      }
    }
    if(state.step === 3){
      const bad = state.pets.find(p=>!p.food_provider || (p.food_provider === 'owner' && !p.food_packed_sealed));
      if(bad){
        toast(bad.food_provider === 'owner' ? `Confirm food is packed/sealed for ${bad.name}` : `Select food option for ${bad.name}`, true);
        return false;
      }
    }
    if(state.step === 4){
      const noOptions = state.pets.find(p=>{
        const product = getProduct(p.productId);
        return !product || !Array.isArray(product.vaccines) || product.vaccines.length === 0;
      });
      if(noOptions){
        toast(`No vaccine options configured for ${noOptions.name}`, true);
        return false;
      }
      const bad = state.pets.find(p=>p.vaccinations.some(v=>!v.name.trim() || !v.expiry));
      if(bad){
        toast(`Complete vaccinations for ${bad.name}`, true);
        return false;
      }
    }
    if(state.step === 5){
      if(!state.vet.name.trim() || !validEmail(state.vet.email) || !state.vet.phone.trim()){
        toast('Complete vet name, email, and phone', true);
        return false;
      }
    }
    if(state.step === 6){
      if(!state.customer.name.trim() || !validEmail(state.customer.email) || !state.customer.phone.trim() || !state.customer.emergency_phone.trim() || !state.customer.address.trim()){
        toast('Complete customer name, email, phones, emergency phone, and address', true);
        return false;
      }
    }
    return true;
  }

  function checkAvailability(){
    if(state.selectedIds.length === 0){
      toast('Select at least one animal first', true);
      return;
    }
    if(!state.checkIn || !state.checkInTime || !state.checkOut || !state.checkOutTime){
      toast('Please select dates and times', true);
      return;
    }
    if(!nights()){
      toast('Check-out must be after check-in', true);
      return;
    }
    if(bookingStart() < new Date(Date.now() - 3600000)){
      toast('Check-in cannot be in the past', true);
      return;
    }

    const btn = $('#pvb-check');
    btn.textContent = 'Checking...';
    btn.disabled = true;
    ajax('pvb_check_availability',{
      check_in: state.checkIn,
      check_in_time: state.checkInTime,
      check_out: state.checkOut,
      check_out_time: state.checkOutTime,
      product_ids: JSON.stringify(state.selectedIds),
      product_quantities: JSON.stringify(state.quantities)
    }).then(res=>{
      btn.textContent = 'Check availability';
      btn.disabled = false;
      const alert = $('#pvb-avail');
      alert.hidden = false;
      if(res.success){
        state.available = true;
        if(res.data.products){
          state.products = state.products.map(product=>res.data.products[product.id] ? {...product, availability: res.data.products[product.id]} : product);
          renderProducts();
        }
        alert.classList.remove('err');
        alert.textContent = `Available. Estimated stay: ${res.data.nights || nights()} night${(res.data.nights || nights()) > 1 ? 's' : ''}.`;
      } else {
        state.available = false;
        if(res.data && res.data.products){
          state.products = state.products.map(product=>res.data.products[product.id] ? {...product, availability: res.data.products[product.id]} : product);
          renderProducts();
        }
        alert.classList.add('err');
        alert.textContent = (res.data && res.data.message) || 'Not available';
      }
      showStep();
    }).catch(()=>{
      btn.textContent = 'Check availability';
      btn.disabled = false;
      toast('Network error', true);
    });
  }

  function submit(){
    const btn = $('#pvb-next');
    btn.disabled = true;
    btn.textContent = 'Processing...';
    const payload = {
      check_in: state.checkIn,
      check_in_time: state.checkInTime,
      check_out: state.checkOut,
      check_out_time: state.checkOutTime,
      vet: state.vet,
      customer: state.customer,
      pets: state.pets.map(p=>({
        product_id: p.productId,
        species: p.species,
        name: p.name,
        gender: p.gender,
        extras: p.extras,
        food_provider: p.food_provider,
        food_packed_sealed: p.food_packed_sealed,
        vaccinations: p.vaccinations,
        care_notes: p.care_notes,
      })),
    };

    ajax('pvb_submit_booking',{payload:JSON.stringify(payload)}).then(res=>{
      if(res.success && res.data && res.data.redirect){
        window.location.href = res.data.redirect;
      } else {
        btn.disabled = false;
        btn.textContent = 'Checkout';
        toast((res.data && res.data.message) || 'Booking failed', true);
      }
    }).catch(()=>{
      btn.disabled = false;
      btn.textContent = 'Checkout';
      toast('Network error', true);
    });
  }

  document.addEventListener('DOMContentLoaded', function(){
    if(!$('#pvb-app')) return;

    updateDateTimeLimits();
    loadProducts();
    $('#pvb-checkin').onchange = e=>{
      state.checkIn = e.target.value;
      if(state.checkOut && state.checkOut < state.checkIn){
        state.checkOut = '';
        $('#pvb-checkout').value = '';
      }
      updateDateTimeLimits();
      resetAvailability();
      openPicker($('#pvb-checkin-time'));
    };
    $('#pvb-checkin-time').onchange = e=>{ state.checkInTime = e.target.value; updateDateTimeLimits(); resetAvailability(); };
    $('#pvb-checkout').onchange = e=>{ state.checkOut = e.target.value; updateDateTimeLimits(); resetAvailability(); openPicker($('#pvb-checkout-time')); };
    $('#pvb-checkout-time').onchange = e=>{ state.checkOutTime = e.target.value; resetAvailability(); };
    $('#pvb-check').onclick = checkAvailability;
    $('#pvb-back').onclick = ()=>{
      state.step = Math.max(0, state.step - 1);
      renderAt(state.step);
    };
    $('#pvb-next').onclick = ()=>{
      if(!validateStep()) return;
      if(state.step === 6){
        submit();
        return;
      }
      state.step++;
      renderAt(state.step);
    };

    showStep();
  });
})();
