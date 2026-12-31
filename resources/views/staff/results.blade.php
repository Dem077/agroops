<div data-directory-fragment>
<div class="contacts-result-heading"><h2>{{ request('department') ? $departments[request('department')] : 'All staff' }}</h2><p class="phonebook-count" role="status">{{ number_format($page->total()) }} {{ $page->total() === 1 ? 'contact' : 'contacts' }}{{ request('q') ? ' found' : '' }}</p></div>
@if($members->isEmpty())
    <div class="directory-empty-state"><x-chat-icon name="search"/><h2>No staff found</h2><p>Try another name, staff ID, or department.</p><a href="{{ route('staff.index') }}" data-directory-reset>View all contacts</a></div>
@else
<div class="phonebook-list">
@foreach($members->groupBy(fn($member) => mb_strtoupper(mb_substr(trim($member->name),0,1))) as $initial=>$contacts)
    <section class="phonebook-letter-group" aria-label="Names starting with {{ $initial }}"><h2 class="phonebook-letter">{{ $initial }}</h2>
    @foreach($contacts as $member)
        @php $editable=auth()->user()->can('manage-staff',$member->department); $account=$member->user; $canConnect=$member->active && $account?->active && $account?->approved_at && $account?->role!=='pending' && $account?->id!==auth()->id(); @endphp
        <article class="phonebook-contact {{ $member->active ? '' : 'phonebook-inactive' }}" data-contact-id="{{ $member->id }}">
            <div class="phonebook-contact-row">
                <span class="phonebook-avatar">@if($account?->avatar_path)<img src="{{ route('profile.avatar',$account) }}" alt="">@else{{ mb_substr($member->name,0,1) }}@endif @if($canConnect)<i data-online-dot="{{ $account->id }}" hidden></i>@endif</span>
                <div class="phonebook-name"><h3>{{ $member->name }}</h3><p>{{ $member->designation ?: 'Staff member' }}</p><div><span class="phonebook-dept-label">{{ $departments[$member->department] }}</span>@if($member->staff_number)<span class="phonebook-id">Staff {{ $member->staff_number }}</span>@endif @if(!$member->active)<span class="phonebook-inactive-label">Inactive</span>@endif</div></div>
                @can('view-staff-contacts')<div class="phonebook-contact-info">@if($member->phone)@foreach(preg_split('/[\/,;]/',$member->phone) as $phone)<a href="tel:{{ preg_replace('/[^+0-9]/','',$phone) }}">{{ trim($phone) }}</a>@endforeach@else<span>No phone number</span>@endif @if($member->email)<a class="phonebook-email" href="mailto:{{ $member->email }}">{{ $member->email }}</a>@endif</div>@endcan
                @if($canConnect)<div class="phonebook-actions"><form method="post" action="{{ route('conversations.store') }}">@csrf<input type="hidden" name="type" value="direct"><input type="hidden" name="participants[]" value="{{ $account->id }}"><button type="submit" class="chat-icon-button" aria-label="Message {{ $member->name }}" title="Send message"><x-chat-icon name="chat"/></button></form><button type="button" class="chat-icon-button" data-call-user="{{ $account->id }}" data-call-name="{{ $member->name }}" disabled aria-label="Voice call {{ $member->name }}" title="Colleague is offline"><x-chat-icon name="phone"/></button><button type="button" class="chat-icon-button" data-call-user="{{ $account->id }}" data-call-type="video" data-call-name="{{ $member->name }}" aria-label="Video call {{ $member->name }}"><x-chat-icon name="video"/></button></div>@endif
            </div>
            @if($editable || auth()->user()->can('view-staff-contacts'))<details class="phonebook-detail" @if(old('_staff_form') === 'member-'.$member->id) open @endif><summary>{{ $editable ? 'Manage contact' : 'Contact details' }}</summary><div class="phonebook-detail-body">@can('view-staff-contacts')<dl><div><dt>Department</dt><dd>{{ $departments[$member->department] }}</dd></div><div><dt>Work location</dt><dd>{{ $member->work_location ?: 'Not entered' }}</dd></div><div><dt>Attendance roster</dt><dd>{{ $member->on_daily_board ? 'Included' : 'Not included' }}</dd></div></dl>@endcan @if($editable)<form method="post" action="{{ route('staff.member.update',$member) }}" class="staff-record-form">@csrf @method('PUT')<x-staff-fields :member="$member" :scope="'member-'.$member->id"/><button class="primary-button">Save contact</button></form>@endif</div></details>@endif
        </article>
    @endforeach
    </section>
@endforeach
</div>
@endif
{{ $page->onEachSide(1)->links('components.phonebook-pagination') }}

</div>
