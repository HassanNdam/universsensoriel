{{-- Comptes sur les réseaux (Univers Sensoriel › Coordonnées › Réseaux sociaux), en pictos ronds. Rien si aucun n'est rempli. --}}
@if ($reseaux = App\reseaux())
  <ul class="reseaux" aria-label="{{ App\texte('reseaux_titre') ?: 'Réseaux sociaux' }}">
    @foreach ($reseaux as [$nom, $url, $picto])
      <li>
        <a href="{{ $url }}" rel="noopener me" target="_blank" title="{{ $nom }}">
          {!! App\icone($picto, 19) !!}
          <span class="sr-only">{{ App\texte('marque') }} sur {{ $nom }} (nouvel onglet)</span>
        </a>
      </li>
    @endforeach
  </ul>
@endif
