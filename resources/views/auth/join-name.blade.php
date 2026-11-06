<x-invitation-entry
    step="Invitación validada"
    heading="¿Cómo te llamas?"
    description="Confirma tu nombre completo. Quedará asociado a tu invitación y podrás volver a entrar con el mismo código."
>
    <form action="{{ route('join.name.store') }}" method="post" class="card grid gap-5">
        @csrf
        <div>
            <label for="name">Nombre completo</label>
            <input id="name" name="name" type="text" autocomplete="name" value="{{ is_string(old('name')) ? old('name') : '' }}" required maxlength="100" @if($errors->has('name')) aria-invalid="true" @endif>
        </div>
        <button class="btn w-full">Confirmar nombre e ingresar</button>
        <a href="{{ route('join') }}" class="muted justify-self-center underline">Volver al código de invitación</a>
    </form>
</x-invitation-entry>
