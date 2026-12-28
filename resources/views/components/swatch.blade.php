@props(['color' => ''])
@php
    $cloth = '#a9ad9f';
    foreach ([
        'indigo' => '#33467a', 'navy' => '#24365e', 'denim' => '#46618f', 'blue' => '#3f73a8', 'black' => '#34383a', 'grey' => '#8b918f', 'gray' => '#8b918f',
        'red' => '#b5443c', 'maroon' => '#77303a', 'pink' => '#d98fa0', 'orange' => '#d9803f', 'yellow' => '#dcb343', 'green' => '#4f8562', 'olive' => '#7b8048',
        'purple' => '#73568f', 'brown' => '#80604a', 'khaki' => '#b3a27a', 'beige' => '#cdbf9f', 'cream' => '#ddd3b8', 'white' => '#d5d3c9',
    ] as $name => $hex) {
        if (str_contains(strtolower((string) $color), $name)) {
            $cloth = $hex;
            break;
        }
    }
@endphp
<div aria-hidden="true" {{ $attributes->class('swatch') }} style="--cloth: {{ $cloth }}"></div>
