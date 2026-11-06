<svg class="block w-full" viewBox="0 0 500 590" aria-hidden="true" focusable="false">
    <defs>
        <radialGradient id="tree-halo"><stop stop-color="#487a59" stop-opacity=".6"/><stop offset="1" stop-color="#487a59" stop-opacity="0"/></radialGradient>
        <linearGradient id="tree-needles" x2="1" y2="1"><stop stop-color="#568662"/><stop offset=".48" stop-color="#20543e"/><stop offset="1" stop-color="#102f27"/></linearGradient>
        <linearGradient id="tree-wood"><stop stop-color="#38241f"/><stop offset=".5" stop-color="#a26542"/><stop offset="1" stop-color="#472c23"/></linearGradient>
        <radialGradient id="tree-red" cx=".34" cy=".24"><stop stop-color="#ffbeb0"/><stop offset=".38" stop-color="#d94e5d"/><stop offset="1" stop-color="#73182f"/></radialGradient>
        <radialGradient id="tree-gold" cx=".34" cy=".24"><stop stop-color="#fff4c9"/><stop offset=".45" stop-color="#edb958"/><stop offset="1" stop-color="#9c5e28"/></radialGradient>
        <radialGradient id="tree-star-glow"><stop stop-color="#ffdf87" stop-opacity=".65"/><stop offset="1" stop-color="#ffdf87" stop-opacity="0"/></radialGradient>
    </defs>

    <ellipse cx="250" cy="307" rx="240" ry="260" fill="url(#tree-halo)"/>
    <path d="M8 544 Q140 506 259 532 T493 544 Q460 580 252 579 Q53 580 8 544Z" fill="#dce6d6" opacity=".17"/>
    <ellipse cx="254" cy="541" rx="179" ry="15" fill="#091c16" opacity=".78"/>

    <g data-roots fill="none" stroke="#916044" stroke-width="7" stroke-linecap="round">
        <path pathLength="1" d="M252 518 Q238 536 196 540 M250 520 Q271 538 310 539 M249 524 Q248 539 227 545"/>
    </g>
    <g data-trunk>
        <path d="M230 532 Q244 448 241 205 L254 131 Q255 415 274 532 Q253 544 230 532Z" fill="url(#tree-wood)"/>
        <path d="M250 511 Q255 476 251 438" fill="none" stroke="#d29162" stroke-width="2" opacity=".5"/>
    </g>
    <g data-branches fill="none" stroke="#8c6547" stroke-width="5" stroke-linecap="round">
        <path d="M249 456 Q153 488 73 479 M250 456 Q334 490 430 479"/>
        <path d="M250 367 Q178 399 114 386 M250 367 Q325 400 382 386"/>
        <path d="M250 270 Q200 306 158 293 M250 270 Q297 307 345 293"/>
        <path d="M250 177 Q223 220 196 216 M250 177 Q275 220 304 216"/>
    </g>
    @foreach([
        [377, 43, 457], [307, 70, 430], [237, 103, 397],
        [174, 135, 365], [119, 171, 329], [83, 204, 296],
    ] as [$top, $left, $right])
        <g data-foliage>
            <path d="M250 {{ $top }} Q206 {{ $top+73 }} {{ $left }} {{ $top+112 }}
                Q{{ $left+23 }} {{ $top+124 }} {{ $left+57 }} {{ $top+117 }}
                L{{ $left+45 }} {{ $top+134 }} Q214 {{ $top+139 }} 250 {{ $top+126 }}
                Q287 {{ $top+139 }} {{ $right-45 }} {{ $top+134 }}
                L{{ $right-57 }} {{ $top+117 }} Q{{ $right-23 }} {{ $top+124 }} {{ $right }} {{ $top+112 }}
                Q294 {{ $top+73 }} 250 {{ $top }}Z" fill="url(#tree-needles)" stroke="#79a581" stroke-opacity=".27"/>
            <path d="M247 {{ $top+30 }} Q218 {{ $top+80 }} {{ $left+54 }} {{ $top+105 }} M252 {{ $top+47 }} Q278 {{ $top+91 }} {{ $right-59 }} {{ $top+107 }}" fill="none" stroke="#a4cda1" stroke-opacity=".25" stroke-width="2" stroke-linecap="round"/>
        </g>
    @endforeach

    <g data-garland fill="none" stroke="#e4bd74" stroke-width="1.5" opacity=".8">
        <path d="M208 189 Q248 213 289 190 M169 250 Q251 289 331 251 M133 326 Q250 375 369 327 M99 400 Q245 453 405 400 M76 472 Q246 527 429 472"/>
    </g>
    @foreach([[225,199],[260,204],[280,196],[183,257],[212,268],[249,274],[288,269],[317,257],[146,332],[185,346],[229,354],[274,354],[321,345],[354,334],[118,406],[161,421],[208,430],[253,433],[297,429],[344,419],[389,406],[94,477],[145,491],[198,500],[253,504],[310,499],[363,490],[413,478]] as $index => [$x, $y])
        <g data-light class="tree-light" fill="{{ ['#ffdb85', '#ffc7bb', '#a6f4d2', '#d8c8ff'][$index % 4] }}"
            style="--delay: {{ ($index % 7) * -.38 }}s">
            <circle class="tree-light-halo" cx="{{ $x }}" cy="{{ $y }}" r="7"/>
            <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ 2.5 + $index % 2 }}"/>
            <circle cx="{{ $x }}" cy="{{ $y }}" r="1" fill="#fff9e8"/>
        </g>
    @endforeach
    @foreach([[232,171],[279,226],[185,231],[225,291],[311,290],[145,301],[171,377],[212,385],[289,388],[351,373],[112,454],[184,466],[282,469],[336,457],[390,446]] as $index => [$x, $y])
        <g data-bauble>
            <path d="M{{ $x }} {{ $y-13 }}v6" stroke="#f4d797" stroke-width="1"/>
            <circle cx="{{ $x }}" cy="{{ $y }}" r="{{ 7 + $index % 3 }}" fill="url(#tree-{{ $index % 2 ? 'gold' : 'red' }})"/>
        </g>
    @endforeach

    <g data-star>
        <circle cx="250" cy="82" r="67" fill="url(#tree-star-glow)"/>
        <path d="m250 48 9 21 23 3-17 15 5 23-20-12-20 12 5-23-17-15 23-3Z" fill="#f8c86e" stroke="#fff0bb" stroke-width="2"/>
        <path d="M250 48v34l15 5-15 11-20 12 5-23 15-5-32-10 23-3Z" fill="#ffecac" opacity=".7"/>
        <g class="tree-star-sparks" fill="#fff0be">
            <path d="m194 64 3 7 7 3-7 3-3 7-3-7-7-3 7-3Z M300 93l2 6 6 2-6 2-2 6-2-6-6-2 6-2Z M291 39l2 5 5 2-5 2-2 5-2-5-5-2 5-2Z"/>
        </g>
    </g>
    <g aria-hidden="true">
        <rect x="78" y="516" width="58" height="34" rx="3" fill="#862b43"/><rect x="102" y="515" width="9" height="36" fill="#e8b667"/>
        <path d="M106 516q-22-18-22-8t22 8q24-17 23-7t-23 7" fill="none" stroke="#edc47b" stroke-width="3"/>
        <rect x="137" y="530" width="36" height="23" rx="3" fill="#b67b3d"/><path d="M153 530v23m-16-14h36" stroke="#ffe0a0" stroke-width="5"/>
        <rect x="353" y="518" width="61" height="35" rx="3" fill="#27644c"/><path d="M381 518v35m-28-23h61" stroke="#eec581" stroke-width="5"/>
        <path d="M383 517q-22-16-23-8t23 8q23-19 24-8t-24 8" fill="none" stroke="#edc47b" stroke-width="3"/>
        <rect x="324" y="536" width="39" height="23" rx="3" fill="#96354a"/><path d="M343 536v23" stroke="#f4ce9a" stroke-width="6"/>
    </g>
</svg>
