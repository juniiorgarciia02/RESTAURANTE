{{-- Abre el comprobante recién generado en una ventana de impresión --}}
@if (session('print'))
    <script>
        window.addEventListener('load', function () {
            window.open(@json(session('print')), 'receipt', 'width=420,height=700');
        });
    </script>
@endif
