type TurmaBase = { id: string; ativa?: boolean; encerra_em?: string };

/** Mesma regra de mp_turma_aberta() em api/_mp.php: ativa e antes de 'encerra_em' (horário de Brasília). */
function turmaAberta(t: TurmaBase, agora = Date.now()) {
  if (!t?.id || !t.ativa || !/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/.test(t.encerra_em ?? '')) return false;
  return agora < Date.parse(`${t.encerra_em!.replace(' ', 'T')}:00-03:00`);
}

/** Turmas à venda agora, ou null se não foi possível consultar. */
export async function carregarTurmas<D extends { turmas: TurmaBase[] } = { turmas: TurmaBase[] }>(): Promise<D | null> {
  // turmas.php filtra pelo relógio do servidor e traz as vagas restantes;
  // turmas.json é o plano B (sem contagem, filtrado pelo relógio do visitante).
  for (const url of ['/api/turmas.php', '/turmas.json']) {
    try {
      const r = await fetch(url, { cache: 'no-store' });
      if (!r.ok) continue;
      const j = await r.json();
      const turmas: TurmaBase[] = j.turmas || [];
      return { ...j, turmas: url.endsWith('.php') ? turmas : turmas.filter((t) => turmaAberta(t)) };
    } catch {
      /* tenta o próximo */
    }
  }
  return null;
}
