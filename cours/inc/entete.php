<?php defined('COURS') || exit; ?>
<header class="bg-[#ffffff] border-b-[0.5px] border-[#e4e4e4] w-full h-24 flex items-center sticky top-0 z-50">
  <nav class="flex justify-between items-center px-12 w-full">
    <a href="/" class="text-2xl font-bold tracking-tighter uppercase text-white font-headline">ENNÉAGRAMME</a>
    <div class="hidden md:flex gap-12">
      <div class="relative group">
        <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/lenneagramme.html">L'Ennéagramme <span class="text-outline text-[10px]">▾</span></a>
        <div class="absolute top-full left-0 bg-[#ffffff] border-[0.5px] border-[#e4e4e4] min-w-[200px] opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50">
          <a href="/enneagramme-personnel.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Personnel</a>
          <a href="/enneagramme-professionnel.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Professionnel</a>
          <a href="/enneagramme-couple.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] transition-colors duration-200">Couple</a>
        </div>
      </div>
      <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/cours/">Cours</a>
      <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/calendrier.html">Calendrier</a>
      <div class="relative group">
        <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333]" href="/ateliers.html">Ateliers <span class="text-outline text-[10px]">▾</span></a>
        <div class="absolute top-full left-0 bg-[#ffffff] border-[0.5px] border-[#e4e4e4] min-w-[240px] opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50">
          <a href="/atelier-introduction.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Introduction</a>
          <a href="/atelier-les-bases.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Les bases</a>
          <a href="/atelier-chez-vous.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Chez vous</a>
          <a href="/atelier-sur-mesure.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] transition-colors duration-200">Sur-mesure</a>
        </div>
      </div>
      <div class="relative group">
        <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/accompagnements.html">Accompagnements <span class="text-outline text-[10px]">▾</span></a>
        <div class="absolute top-full left-0 bg-[#ffffff] border-[0.5px] border-[#e4e4e4] min-w-[280px] opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-50">
          <a href="/entretien-exploratoire.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Entretien exploratoire</a>
          <a href="/seance-accompagnement.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] border-b-[0.5px] border-[#e4e4e4] transition-colors duration-200">Séance individuelle</a>
          <a href="/accompagnement-exploratoire.html" class="block px-6 py-4 font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white hover:bg-[#f8f8f8] transition-colors duration-200">Accompagnement exploratoire</a>
        </div>
      </div>
      <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/a-propos.html">À propos</a>
      <a class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors duration-400" href="/blog.html">Blog</a>
    </div>
    <div class="flex items-center gap-4">
      <?php if ($nbPanier): ?><a class="espace sac" href="/cours/panier.php" aria-label="Panier (<?= $nbPanier ?>)"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 8h14l1 12H4zM9 8V6.5a3 3 0 0 1 6 0V8"/></svg><?= $nbPanier ?></a><?php endif ?>
      <a class="espace" href="<?= e($lienEspace) ?>" aria-label="Votre espace"><span class="moi-texte">Votre espace</span><svg class="moi-icone" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c.6-4.5 3.6-7 8-7s7.400 2.500 8 7"/></svg></a>
      <a class="hidden md:block bg-white text-[#ffffff] font-label font-bold text-[11px] tracking-widest uppercase px-8 py-3 hover:bg-[#333333] transition-colors duration-300" href="mailto:benjamin@enneagramme.co">Contact</a>
      <button id="burger" class="md:hidden flex flex-col justify-center gap-[5px] p-2" onclick="toggleMenu()" aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="mobile-menu">
        <span class="block w-6 h-[1.5px] bg-white transition-all duration-300"></span>
        <span class="block w-6 h-[1.5px] bg-white transition-all duration-300"></span>
        <span class="block w-6 h-[1.5px] bg-white transition-all duration-300"></span>
      </button>
    </div>
  </nav>
</header>
<div id="mobile-menu" class="hidden fixed top-24 left-0 w-full bg-[#ffffff] border-b-[0.5px] border-[#e4e4e4] z-40 px-12 py-8 flex-col gap-6">
  <a href="/lenneagramme.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">L'Ennéagramme</a>
  <div class="pl-4 flex flex-col gap-4 border-l-[0.5px] border-[#e4e4e4]">
    <a href="/enneagramme-personnel.html" class="font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white transition-colors">Personnel</a>
    <a href="/enneagramme-professionnel.html" class="font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white transition-colors">Professionnel</a>
    <a href="/enneagramme-couple.html" class="font-label text-[11px] uppercase tracking-[0.15em] text-[#767676] hover:text-white transition-colors">Couple</a>
  </div>
  <a href="/cours/" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">Cours</a>
  <a href="/calendrier.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">Calendrier</a>
  <a href="/ateliers.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333]">Ateliers</a>
  <a href="/accompagnements.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">Accompagnements</a>
  <a href="/a-propos.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">À propos</a>
  <a href="/blog.html" class="font-headline font-bold tracking-tighter uppercase text-sm text-[#333333] hover:text-white transition-colors">Blog</a>
  <a href="mailto:benjamin@enneagramme.co" class="bg-white text-[#ffffff] font-label font-bold text-[11px] tracking-widest uppercase px-8 py-3 hover:bg-[#333333] transition-colors duration-300 text-center mt-2">Contact</a>
</div>
<script>function toggleMenu(){var m=document.getElementById('mobile-menu');var b=document.getElementById('burger');var open=m.style.display==='flex';m.style.display=open?'none':'flex';b.setAttribute('aria-expanded',open?'false':'true');b.setAttribute('aria-label',open?'Ouvrir le menu':'Fermer le menu');}</script>
