<option value="">Choose</option>
<optgroup label="Income, added to profit">
    @foreach (config('receipt_categories') as $key => $c)@if ($c['income'])<option value="{{ $key }}">{{ $c['label'] }}</option>@endif @endforeach
</optgroup>
<optgroup label="Not income">
    @foreach (config('receipt_categories') as $key => $c)@unless ($c['income'])<option value="{{ $key }}">{{ $c['label'] }}</option>@endunless @endforeach
</optgroup>
