'use client';

import React, { useEffect, useMemo, useState } from 'react';
import Image from 'next/image';
import { Calendar, MapPin, Gift, CheckCircle2, Clock, Lock, ArrowLeft, Users } from 'lucide-react';

// ── Tipos (espelham turmas.json) ────────────────────────────────────────────
type Bloco =
  | { hora: string; texto: string }
  | { topico: string }
  | { grupo: string; itens: string[] };

type Turma = {
  id: string;
  modalidade?: string;
  titulo: string;
  cidade?: string;
  datas?: string;
  horario?: string;
  local?: string;
  endereco?: string;
  contato_local?: string;
  imagem?: string;
  vagas?: number;
  vagas_restantes?: number | null;
  preco_pix: number;
  preco_cartao: number;
  max_parcelas?: number;
  bonus?: string;
  grade_intro?: string;
  grade?: { dia: string; blocos: Bloco[] }[];
  observacoes?: string;
};

type Dados = { termos_url?: string; privacidade_url?: string; turmas: Turma[] };

const WHATSAPP = 'https://api.whatsapp.com/send/?phone=5521985756901&text=';

// ── Helpers ─────────────────────────────────────────────────────────────────
const brl = (v: number) => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
const digits = (v: string) => v.replace(/\D/g, '');

const maskTelefone = (v: string) => {
  const d = digits(v).slice(0, 11);
  if (d.length <= 2) return d.length ? `(${d}` : '';
  if (d.length <= 6) return `(${d.slice(0, 2)}) ${d.slice(2)}`;
  if (d.length <= 10) return `(${d.slice(0, 2)}) ${d.slice(2, 6)}-${d.slice(6)}`;
  return `(${d.slice(0, 2)}) ${d.slice(2, 7)}-${d.slice(7)}`;
};
const maskCpf = (v: string) =>
  digits(v).slice(0, 11)
    .replace(/(\d{3})(\d)/, '$1.$2')
    .replace(/(\d{3})(\d)/, '$1.$2')
    .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
const maskCep = (v: string) => digits(v).slice(0, 8).replace(/(\d{5})(\d)/, '$1-$2');

function cpfValido(v: string) {
  const c = digits(v);
  if (c.length !== 11 || /^(\d)\1{10}$/.test(c)) return false;
  for (let t = 9; t < 11; t++) {
    let s = 0;
    for (let i = 0; i < t; i++) s += Number(c[i]) * (t + 1 - i);
    if (Number(c[t]) !== ((10 * s) % 11) % 10) return false;
  }
  return true;
}

const trackFb = (event: string, data?: Record<string, unknown>) => {
  if (typeof window !== 'undefined' && (window as any).fbq) (window as any).fbq('track', event, data);
};

// ── Página ──────────────────────────────────────────────────────────────────
export default function Inscricao() {
  const [dados, setDados] = useState<Dados | null>(null);
  const [erroCarga, setErroCarga] = useState(false);
  const [turmaId, setTurmaId] = useState('');

  useEffect(() => {
    const carregar = async () => {
      // turmas.php traz as vagas restantes; turmas.json é o plano B (mesmo conteúdo, sem contagem).
      for (const url of ['/api/turmas.php', '/turmas.json']) {
        try {
          const r = await fetch(url, { cache: 'no-store' });
          if (!r.ok) continue;
          const j = await r.json();
          const turmas: Turma[] = (j.turmas || []).filter((t: any) => t && t.id && t.ativa !== false);
          setDados({ ...j, turmas });
          const pedida = new URLSearchParams(window.location.search).get('turma');
          setTurmaId(turmas.find((t) => t.id === pedida)?.id || turmas[0]?.id || '');
          return;
        } catch {
          /* tenta o próximo */
        }
      }
      setErroCarga(true);
    };
    carregar();
  }, []);

  const turma = useMemo(() => dados?.turmas.find((t) => t.id === turmaId) || null, [dados, turmaId]);

  return (
    <div className="min-h-screen bg-[#F4F6F5]">
      <header className="bg-white/80 backdrop-blur border-b border-black/5">
        <div className="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
          <a href="/" aria-label="Voltar ao site">
            <Image src="/images/logo_ccf.svg" alt="Cabeleireiro Científico Formulador" width={180} height={40} className="h-9 w-auto" />
          </a>
          <a href="/" className="text-sm text-brand-dark/70 hover:text-brand-green inline-flex items-center gap-1">
            <ArrowLeft className="w-4 h-4" /> Voltar ao site
          </a>
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-4 sm:px-6 pt-6 pb-24 sm:pt-10 lg:pb-10">
        {!dados && !erroCarga && <p className="text-center text-brand-dark/60 py-24">Carregando turmas…</p>}

        {(erroCarga || (dados && !turma)) && (
          <div className="bg-white rounded-3xl p-10 text-center shadow-sm max-w-xl mx-auto">
            <h1 className="text-2xl text-brand-dark mb-3">Nenhuma turma com inscrições abertas</h1>
            <p className="text-brand-dark/70 mb-6">Fale com a gente pelo WhatsApp para saber das próximas turmas.</p>
            <a href={WHATSAPP + encodeURIComponent('Olá! Quero saber das próximas turmas do curso CCF.')} target="_blank" rel="noopener noreferrer"
              className="inline-block bg-brand-green text-white px-8 py-3 rounded-full font-bold">Falar no WhatsApp</a>
          </div>
        )}

        {dados && turma && (
          <div className="grid lg:grid-cols-[minmax(0,1fr)_420px] gap-6 lg:gap-8 items-start">
            <DetalhesTurma turma={turma} turmas={dados.turmas} onTrocarTurma={setTurmaId} />
            <FormularioPagamento turma={turma} termosUrl={dados.termos_url} privacidadeUrl={dados.privacidade_url} />
          </div>
        )}

        {dados && turma && (
          <a href="#pagamento"
            className="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-brand-green text-white text-center font-bold py-4 shadow-[0_-4px_16px_rgba(0,0,0,0.12)]">
            Garantir minha vaga · {brl(turma.preco_pix)} no Pix
          </a>
        )}
      </main>
    </div>
  );
}

// ── Coluna da esquerda: dados e grade da turma ──────────────────────────────
function DetalhesTurma({ turma, turmas, onTrocarTurma }: { turma: Turma; turmas: Turma[]; onTrocarTurma: (id: string) => void }) {
  return (
    <article className="bg-white rounded-3xl overflow-hidden shadow-sm">
      {turma.imagem && (
        <div className="relative aspect-[16/9] bg-brand-dark">
          <Image src={turma.imagem} alt={`Turma ${turma.cidade ?? ''}`} fill sizes="(min-width:1024px) 700px, 100vw" className="object-cover" priority />
          <div className="absolute inset-0 bg-gradient-to-t from-brand-dark/80 via-brand-dark/10 to-transparent" />
          {turma.cidade && (
            <span className="absolute left-5 bottom-5 bg-brand-green text-white font-serif font-bold text-xl sm:text-2xl px-5 py-2 rounded-xl uppercase tracking-wide">
              {turma.cidade}
            </span>
          )}
        </div>
      )}

      <div className="p-5 sm:p-8 space-y-6">
        {turmas.length > 1 && (
          <label className="block">
            <span className="text-sm font-semibold text-brand-dark">Escolha a turma</span>
            <select value={turma.id} onChange={(e) => onTrocarTurma(e.target.value)}
              className="mt-1 w-full rounded-xl border border-black/10 bg-white px-4 py-3 text-brand-dark focus:outline-none focus:ring-2 focus:ring-brand-green">
              {turmas.map((t) => (
                <option key={t.id} value={t.id}>{[t.cidade, t.datas].filter(Boolean).join(' · ') || t.titulo}</option>
              ))}
            </select>
          </label>
        )}

        <div>
          {turma.modalidade && <p className="text-xs font-bold tracking-widest uppercase text-brand-green mb-2">{turma.modalidade}</p>}
          <h1 className="text-2xl sm:text-3xl text-brand-dark leading-tight">{turma.titulo}</h1>
        </div>

        <div className="rounded-2xl border border-amber-200 bg-amber-50/60 p-5 space-y-3 text-brand-dark">
          {turma.datas && (
            <p className="flex gap-3"><Calendar className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
              <span><strong>{turma.datas}</strong>{turma.horario && <> · {turma.horario}</>}</span></p>
          )}
          {turma.local && (
            <p className="flex gap-3"><MapPin className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
              <span><strong>{turma.local}</strong>{turma.endereco && <> — {turma.endereco}</>}</span></p>
          )}
          {turma.bonus && (
            <p className="flex gap-3"><Gift className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
              <span>Bônus incluso: <strong>{turma.bonus}</strong></span></p>
          )}
        </div>

        {turma.grade && turma.grade.length > 0 && (
          <section>
            <h2 className="text-xl text-brand-dark mb-1">Grade do curso</h2>
            {turma.grade_intro && <p className="text-brand-dark/70 mb-5">{turma.grade_intro}</p>}
            <div className="space-y-6">
              {turma.grade.map((dia) => (
                <div key={dia.dia}>
                  <h3 className="bg-brand-green text-white text-sm font-sans font-bold px-4 py-2 rounded-lg mb-3">{dia.dia}</h3>
                  <ul className="space-y-2.5">
                    {dia.blocos.map((b, i) => <BlocoGrade key={i} bloco={b} />)}
                  </ul>
                </div>
              ))}
            </div>
          </section>
        )}

        {(turma.observacoes || turma.contato_local) && (
          <div className="text-sm text-brand-dark/70 space-y-1 border-t border-black/5 pt-5">
            {turma.observacoes && <p>{turma.observacoes}</p>}
            {turma.contato_local && <p>{turma.contato_local}</p>}
          </div>
        )}
      </div>
    </article>
  );
}

function BlocoGrade({ bloco }: { bloco: Bloco }) {
  if ('hora' in bloco) {
    return (
      <li className="flex items-center gap-3 text-brand-dark">
        <span className="inline-flex items-center gap-1 bg-amber-100 text-amber-800 text-xs font-bold px-2.5 py-1 rounded-full">
          <Clock className="w-3.5 h-3.5" />{bloco.hora}
        </span>
        <span>{bloco.texto}</span>
      </li>
    );
  }
  if ('topico' in bloco) {
    return (
      <li className="flex gap-3 text-brand-dark/85">
        <CheckCircle2 className="w-5 h-5 text-brand-green shrink-0 mt-0.5" />
        <span>{bloco.topico}</span>
      </li>
    );
  }
  return (
    <li className="pt-1">
      <p className="text-xs font-bold tracking-wider text-brand-dark mb-2">{bloco.grupo}</p>
      <div className="flex flex-wrap gap-2">
        {bloco.itens.map((it) => (
          <span key={it} className="text-sm bg-brand-green/10 text-brand-dark px-3 py-1 rounded-full border border-brand-green/20">{it}</span>
        ))}
      </div>
    </li>
  );
}

// ── Coluna da direita: valores e formulário ─────────────────────────────────
function FormularioPagamento({ turma, termosUrl, privacidadeUrl }: { turma: Turma; termosUrl?: string; privacidadeUrl?: string }) {
  const [f, setF] = useState({ nome: '', email: '', telefone: '', cpf: '', instagram: '', cep: '', numero: '', rua: '', bairro: '', cidade: '', uf: '' });
  const [aceite, setAceite] = useState(false);
  const [erro, setErro] = useState('');
  const [enviando, setEnviando] = useState(false);
  const [cepStatus, setCepStatus] = useState<'' | 'buscando' | 'ok' | 'erro'>('');

  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement>) => {
    let v = e.target.value;
    if (k === 'telefone') v = maskTelefone(v);
    if (k === 'cpf') v = maskCpf(v);
    if (k === 'cep') v = maskCep(v);
    setF((p) => ({ ...p, [k]: v }));
  };

  // Endereço preenchido sozinho pelo CEP (ViaCEP).
  useEffect(() => {
    const cep = digits(f.cep);
    if (cep.length !== 8) { setCepStatus(''); return; }
    let cancelado = false;
    setCepStatus('buscando');
    fetch(`https://viacep.com.br/ws/${cep}/json/`)
      .then((r) => r.json())
      .then((j) => {
        if (cancelado) return;
        if (j.erro) { setCepStatus('erro'); return; }
        setF((p) => ({ ...p, rua: j.logradouro || '', bairro: j.bairro || '', cidade: j.localidade || '', uf: j.uf || '' }));
        setCepStatus('ok');
      })
      .catch(() => !cancelado && setCepStatus('erro'));
    return () => { cancelado = true; };
  }, [f.cep]);

  const esgotada = turma.vagas_restantes === 0;
  const parcelas = Math.max(1, Math.min(12, turma.max_parcelas ?? 12));

  const onSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    const metodo = ((e.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null)?.value === "cartao" ? "cartao" : "pix";
    // Grava a forma escolhida num campo oculto: botão desativado não é enviado pelo navegador.
    const campoMetodo = e.currentTarget.elements.namedItem("metodo") as HTMLInputElement | null;
    if (campoMetodo) campoMetodo.value = metodo;
    const problema =
      f.nome.trim().split(/\s+/).length < 2 ? 'Informe seu nome completo (nome e sobrenome).'
      : !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.trim()) ? 'Informe um e-mail válido.'
      : digits(f.telefone).length < 10 ? 'Informe o telefone com DDD.'
      : !cpfValido(f.cpf) ? 'CPF inválido. Confira os números.'
      : digits(f.cep).length !== 8 || !f.numero.trim() ? 'Informe o CEP e o número do endereço.'
      : !aceite ? 'É preciso aceitar os termos e a política de privacidade.'
      : '';
    if (problema) { e.preventDefault(); setErro(problema); return; }
    setErro('');
    setTimeout(() => setEnviando(true), 0);
    trackFb('InitiateCheckout', { value: metodo === 'pix' ? turma.preco_pix : turma.preco_cartao, currency: 'BRL', content_name: turma.titulo });
    // Se o usuário voltar do Mercado Pago pelo botão "voltar", reativa os botões.
    window.addEventListener('pageshow', () => setEnviando(false), { once: true });
  };

  const input = 'w-full rounded-xl border border-black/10 bg-white px-4 py-3 text-brand-dark placeholder:text-black/30 focus:outline-none focus:ring-2 focus:ring-brand-green';
  const label = 'block text-sm font-semibold text-brand-dark mb-1';
  const ajuda = 'text-xs text-brand-dark/50 mt-1';

  return (
    <aside id="pagamento" className="lg:sticky lg:top-6 scroll-mt-4">
      <form action="/api/checkout.php" method="POST" onSubmit={onSubmit} noValidate className="bg-white rounded-3xl shadow-sm p-5 sm:p-7 space-y-5">
        <input type="hidden" name="turma" value={turma.id} />
        <input type="hidden" name="metodo" defaultValue="pix" />
        <input type="hidden" name="rua" value={f.rua} />
        <input type="hidden" name="bairro" value={f.bairro} />
        <input type="hidden" name="cidade" value={f.cidade} />
        <input type="hidden" name="uf" value={f.uf} />
        <input type="hidden" name="aceite" value={aceite ? 'sim' : ''} />

        <div className="flex items-center justify-between text-sm">
          <span className="inline-flex items-center gap-1.5 text-brand-green font-semibold"><Lock className="w-4 h-4" /> Pagamento seguro</span>
          {typeof turma.vagas_restantes === 'number' && (
            <span className={`inline-flex items-center gap-1.5 font-semibold ${turma.vagas_restantes <= 5 ? 'text-red-600' : 'text-brand-dark/70'}`}>
              <Users className="w-4 h-4" />
              {esgotada ? 'Vagas esgotadas' : `${turma.vagas_restantes} vaga${turma.vagas_restantes === 1 ? '' : 's'} disponíve${turma.vagas_restantes === 1 ? 'l' : 'is'}`}
            </span>
          )}
        </div>

        <div className="rounded-2xl bg-brand-bg border border-black/5 p-4">
          <p className="text-xs text-brand-dark/60">Valor do curso</p>
          <p className="text-sm text-brand-dark/50"><s>{brl(turma.preco_cartao)}</s> no cartão (até {parcelas}x)</p>
          <p className="text-3xl font-bold text-brand-green leading-tight">{brl(turma.preco_pix)} <span className="text-base font-semibold">no Pix</span></p>
          <p className="text-xs text-brand-dark/50 mt-1">O valor depende da forma de pagamento.</p>
        </div>

        <div>
          <label className={label} htmlFor="nome">Nome completo</label>
          <input id="nome" name="nome" autoComplete="name" required value={f.nome} onChange={set('nome')} className={input} />
        </div>
        <div>
          <label className={label} htmlFor="email">E-mail</label>
          <input id="email" name="email" type="email" autoComplete="email" required placeholder="voce@email.com" value={f.email} onChange={set('email')} className={input} />
          <p className={ajuda}>Enviaremos a confirmação da inscrição para este e-mail.</p>
        </div>
        <div className="grid sm:grid-cols-2 gap-4">
          <div>
            <label className={label} htmlFor="telefone">Telefone / WhatsApp</label>
            <input id="telefone" name="telefone" type="tel" inputMode="tel" autoComplete="tel-national" required placeholder="(21) 99999-9999" value={f.telefone} onChange={set('telefone')} className={input} />
          </div>
          <div>
            <label className={label} htmlFor="cpf">CPF</label>
            <input id="cpf" name="cpf" inputMode="numeric" required placeholder="000.000.000-00" value={f.cpf} onChange={set('cpf')} className={input} />
            <p className={ajuda}>Necessário para a nota fiscal.</p>
          </div>
        </div>
        <div>
          <label className={label} htmlFor="instagram">Instagram <span className="font-normal text-brand-dark/50">(opcional)</span></label>
          <input id="instagram" name="instagram" placeholder="@seunome" value={f.instagram} onChange={set('instagram')} className={input} />
        </div>
        <div className="grid grid-cols-[1fr_110px] gap-4">
          <div>
            <label className={label} htmlFor="cep">CEP</label>
            <input id="cep" name="cep" inputMode="numeric" autoComplete="postal-code" required placeholder="00000-000" value={f.cep} onChange={set('cep')} className={input} />
          </div>
          <div>
            <label className={label} htmlFor="numero">Número</label>
            <input id="numero" name="numero" required placeholder="123" value={f.numero} onChange={set('numero')} className={input} />
          </div>
        </div>
        <p className={ajuda + ' -mt-3'}>
          {cepStatus === 'buscando' && 'Buscando endereço…'}
          {cepStatus === 'ok' && `${[f.rua, f.bairro].filter(Boolean).join(', ')}${f.rua || f.bairro ? ' — ' : ''}${f.cidade}/${f.uf}`}
          {cepStatus === 'erro' && 'CEP não encontrado. Confira os números.'}
          {cepStatus === '' && 'O endereço é preenchido sozinho.'}
        </p>

        <label className="flex gap-3 text-sm text-brand-dark/80 cursor-pointer">
          <input type="checkbox" checked={aceite} onChange={(e) => setAceite(e.target.checked)} className="mt-0.5 w-5 h-5 accent-[#008C45] shrink-0" />
          <span>
            Li e aceito os{' '}
            {termosUrl ? <a href={termosUrl} target="_blank" rel="noopener noreferrer" className="underline text-brand-green">termos</a> : 'termos'}
            {' '}e a{' '}
            {privacidadeUrl ? <a href={privacidadeUrl} target="_blank" rel="noopener noreferrer" className="underline text-brand-green">política de privacidade</a> : 'política de privacidade'}.
          </span>
        </label>

        {erro && <p role="alert" className="text-sm text-red-700 bg-red-50 border border-red-200 rounded-xl px-4 py-3">{erro}</p>}

        <div className="space-y-3">
          <button type="submit" value="pix" disabled={enviando || esgotada}
            className="w-full bg-brand-green hover:bg-brand-dark text-white font-bold py-4 rounded-2xl transition-colors disabled:opacity-60 cursor-pointer disabled:cursor-not-allowed">
            Pagar no Pix · {brl(turma.preco_pix)}
          </button>
          <button type="submit" value="cartao" disabled={enviando || esgotada}
            className="w-full bg-[#009ee3] hover:bg-[#0080b8] text-white font-bold py-4 rounded-2xl transition-colors disabled:opacity-60 cursor-pointer disabled:cursor-not-allowed">
            Pagar no cartão · {brl(turma.preco_cartao)} <span className="font-normal">(até {parcelas}x)</span>
          </button>
        </div>

        <p className="text-xs text-brand-dark/60 leading-relaxed">
          O valor em destaque vale só para pagamento no Pix; no cartão vale o valor cheio. A forma escolhida fica travada no pagamento.
        </p>

        <div className="flex items-center justify-center gap-2 text-xs text-brand-dark/60 border-t border-black/5 pt-4">
          <span>Pagamento processado por</span>
          <Image src="/images/mercadopago/mercadopago-logo.svg" alt="Mercado Pago" width={58} height={28} className="h-7 w-auto" />
        </div>
        <p className="text-xs text-brand-dark/50 text-center leading-relaxed">
          Depois do pagamento aprovado você recebe a confirmação por e-mail. Direito de arrependimento em até 7 dias, conforme o Código de Defesa do Consumidor.
        </p>
      </form>
    </aside>
  );
}
