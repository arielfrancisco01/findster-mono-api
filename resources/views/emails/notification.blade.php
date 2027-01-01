<x-mail::message>
# {{ $heading }}

{{ $text }}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
Abrir no KIAME
</x-mail::button>
@endif

Por segurança, este email não inclui nomes, números de documentos nem outros dados pessoais: esses ficam dentro da plataforma, depois de iniciar sessão.

<x-mail::subcopy>
Recebeu este email porque tem uma conta no KIAME. Pode desligar os emails no seu perfil; as notificações dentro da plataforma mantêm-se.
</x-mail::subcopy>
</x-mail::message>
