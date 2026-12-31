@php
    $sampleRows = array_slice($state['rows'], 0, 105, true);
@endphp
<script>
    (() => {
        const rows = {{ Illuminate\Support\Js::from($sampleRows) }};
        const form = document.getElementById('bulk-mapping');
        const header = form.elements.header;
        const table = document.getElementById('bn-sample');
        const choices = [form.elements.username, form.elements.full_name];
        const letters = Array.from(choices[0].options, option => option.value).slice(1);
        const numbers = Object.keys(rows).map(Number);
        function refresh() {
            const selected = Number(header.value);
            const data = numbers.filter(n => n > selected);
            const visible = numbers.filter(n => n >= selected).slice(0, 3);
            table.replaceChildren();
            for (const number of visible) {
                const row = table.insertRow();
                if (number === selected) row.className = 'chosen';
                if (number <= 100) row.dataset.number = number;
                const first = row.insertCell();
                first.className = 'bn-row';
                first.textContent = number;
                for (const letter of letters) {
                    const cell = row.insertCell();
                    cell.textContent = rows[number][letter] ?? '';
                    cell.title = cell.textContent;
                }
            }
            document.getElementById('bn-hint').textContent = selected
                ? 'Baris ' + selected + ' ditandai hijau. Hanya baris di bawahnya yang akan diproses.'
                : 'Semua baris dibaca sebagai data karyawan, termasuk baris pertama.';
            for (const choice of choices) {
                for (const option of choice.options) {
                    if (!option.value) continue;
                    const title = rows[selected]?.[option.value];
                    option.textContent = 'Kolom ' + option.value + (title ? ' — ' + title : '');
                }
                const examples = data.map(n => rows[n][choice.value]).filter(Boolean).slice(0, 2);
                document.getElementById('bn-' + choice.name).textContent = !choice.value
                    ? 'Pilih kolom untuk melihat contoh isinya.'
                    : examples.length ? 'Contoh isi · ' + examples.join(' · ') : 'Belum ada contoh isi untuk kolom ini.';
            }
            choices[1].setCustomValidity(choices[0].value && choices[0].value === choices[1].value
                ? 'Gunakan dua kolom yang berbeda.' : '');
        }
        table.addEventListener('click', event => {
            const number = event.target.closest('tr')?.dataset.number;
            if (!number || header.value === number) return;
            header.value = number;
            header.dispatchEvent(new Event('change', {bubbles: true}));
        });
        form.addEventListener('change', event => {
            if (event.target === header) choices.forEach(choice => choice.value = '');
            const preview = document.getElementById('bulk-preview');
            if (preview) {
                preview.hidden = true;
                const steps = document.querySelectorAll('#bulk-names .bn-flow li');
                steps[2].removeAttribute('aria-current');
                steps[1].classList.remove('done');
                steps[1].setAttribute('aria-current', 'step');
                steps[1].querySelector('b').textContent = '2';
            }
            refresh();
        });
        refresh();
    })();
</script>
