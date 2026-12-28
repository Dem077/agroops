@props(['member'=>null,'scope'=>''])
@php
    $editing = old('_staff_form') === $scope;
    $field = fn($key) => $editing ? old($key) : $member?->{$key};
@endphp
<input type="hidden" name="_staff_form" value="{{ $scope }}">
<label>Name<input name="name" value="{{ $field('name') }}" required maxlength="200" autocomplete="name"></label>
<label>Work location<input name="work_location" value="{{ $field('work_location') }}" maxlength="150" placeholder="e.g. Warehouse"></label>
<label>Designation<input name="designation" value="{{ $field('designation') }}" maxlength="120" placeholder="e.g. Executive"></label>
<label>Phone number<input name="phone" type="tel" inputmode="tel" value="{{ $field('phone') }}" maxlength="50" autocomplete="tel" placeholder="e.g. +960 …"></label>
<label>Email address<input name="email" type="email" value="{{ $field('email') }}" maxlength="255" autocomplete="email" placeholder="name@company.com"></label>
<label class="staff-active"><input type="checkbox" name="active" value="1" @checked($editing ? old('active',false) : (!$member || $member->active))> Active staff member</label>

<input type="hidden" name="on_daily_board" value="0"><label class="staff-active"><input type="checkbox" name="on_daily_board" value="1" @checked($editing ? old('on_daily_board',false) : (!$member || $member->on_daily_board))> Include in daily attendance board</label>
