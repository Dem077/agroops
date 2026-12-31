@props(['instructions', 'department'])
@if($instructions->isNotEmpty())
<section class="admin-instructions" aria-label="Admin instructions"><h2>From Admin</h2>
@foreach($instructions as $instruction)
    @php $completion=$instruction->completions[$department] ?? null; @endphp
    <article class="instruction-card {{ $completion ? 'completed' : '' }}"><header><strong>{{ $instruction->author->name }}</strong><time>{{ $instruction->created_at->format('d M · H:i') }}</time></header><p>{{ $instruction->body }}</p>
    @if($instruction->due_date)<small>Due {{ $instruction->due_date->format('d M Y') }}</small>@endif
    @if($completion)<p class="instruction-completed">Completed by {{ $completion['name'] }} · {{ \Carbon\CarbonImmutable::parse($completion['completed_at'])->format('d M H:i') }}</p>
    @else @can('edit-department', $department)<form method="post" action="{{ route('instructions.complete', [$instruction, $department]) }}" data-navigate>@csrf<button class="primary-button">Mark {{ \App\Support\BoardSchema::DEPARTMENTS[$department] }} completed</button></form>@endcan @endif
    </article>
@endforeach
</section>
@endif
