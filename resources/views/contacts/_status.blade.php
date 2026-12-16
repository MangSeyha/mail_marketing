@php($map = ['subscribed' => 'green', 'unsubscribed' => 'gray', 'pending' => 'amber', 'cleaned' => 'red'])
<span class="badge badge-{{ $map[$status] ?? 'gray' }}">{{ ucfirst($status) }}</span>
