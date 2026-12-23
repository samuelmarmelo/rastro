# Changelog

Formato: [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/).
Versões: [SemVer](https://semver.org/lang/pt-BR/).

## [Não publicado]

## [1.2.1] - 2026-12-23

### Segurança

- Com o plugin desativado e uma atualização já oferecida, o WordPress podia
  instalar o pacote sem conferir a assinatura. Agora ele não baixa nada.
- Atualização automática: as 48 h contam também da data dos arquivos, e só valem
  para a versão que o WordPress vai instalar.

### Alterado

- Arquivos do pacote idênticos aos do repositório, também quando a versão é
  montada no Windows.
- Chave de assinatura nova (chave 3, 2026-12-23), ao lado da chave 2. Esta
  versão sai assinada pela chave 3: sites com 1.2.0 ou anterior não a aceitam
  sozinhos. Instale esta versão uma vez à mão (Plugins, Adicionar novo, Enviar
  plugin); as seguintes chegam sozinhas.

## [1.2.0] - 2026-12-04

### Adicionado

- Relatórios: pedidos detalhados, um por linha, em Excel e CSV (aba Relatórios, "Pedidos detalhados"), no nível da planilha de pedidos da loja: número, status, cliente, datas de pedido, pagamento e conclusão, endereço com número e bairro, envio, pagamento, cupom, desconto, taxas e descontos no carrinho, frete, imposto, total, reembolso, itens com quantidade, SKU e estoque, e-mail, telefone, CPF/CNPJ, observação e a origem da visita. Filtro `rastro_relatorio_pedidos_colunas` para tirar colunas.

### Segurança

- Chave de assinatura das atualizações trocada (chave 2, 2026-12-04). A chave 1 ficava num computador que não existe mais e saiu da lista. Sites com 1.0.0 ou 1.1.0 não aceitam versão assinada pela chave nova: instale esta versão uma vez à mão (Plugins, Adicionar novo, Enviar plugin); as seguintes chegam sozinhas.

## [1.1.0] - 2026-11-16

### Adicionado
- Logs no PostHog Logs: falhas do Rastro no servidor (OTLP, sem dado
  pessoal) e no navegador (`posthog.captureLog`, depois do aceite), API
  `window.rastro.log()` e `rastro_log()`, console do navegador opcional
  (`docs/LOGS.md`).
- Meta Pixel no cabeçalho, como a Meta pede (`meta_cabecalho`, padrão
  ligado): fila `fbq` no `<head>` sem pedido à Meta antes do aceite; no
  modo básico, o código base completo no `<head>` e o `<noscript>` no
  rodapé.
- Aba Verificações no painel, com a verificação do Google (que estava na
  aba Geral) e a verificação de domínio da Meta
  (`facebook-domain-verification`).
- Verificação do site no Pinterest (`p:domain_verify`) na aba Verificações.
- TikTok: código base oficial no topo do `<head>` no modo básico
  (`tiktok_cabecalho`), `ttq.revokeConsent()` na revogação, `content_ids`
  nos eventos e arquivo de verificação `.txt` na raiz do site (assinatura
  do TikTok for Developers e outros serviços).
- Pacote para o diretório do WordPress.org (`tools/wporg.mjs`): mesmo
  código, sem o atualizador próprio e sem `Update URI`; `readme.txt` no
  formato do diretório com a seção de serviços externos
  (`docs/WORDPRESS-ORG.md`).

### Mudado
- CI também em PHP 8.5.

## [1.0.0] - 2026-11-16

Primeira versão pública, distribuída pelo repositório público e atualizada
por versões assinadas.

### Adicionado
- Atualizador do plugin: oferece a última versão publicada, baixa sem
  token e sem seguir redirecionamento, confere tamanho, SHA-256 e a
  assinatura Ed25519 antes de instalar; atualização automática com opção
  de desligar (`RASTRO_ATUALIZAR_AUTO`).
- Instalador do plugin próprio para sites com o Rastro embutido: aviso com
  o botão Instalar ou Ativar, mesmo download conferido.
- Cabeçalho `Update URI`: o WordPress não confunde o Rastro com outro
  plugin de mesmo nome.
- Release assinada (`tools/release.mjs`, `tools/chave.mjs`), CI em PHP 7.4
  e 8.4 e política de segurança (`SECURITY.md`).

## [0.1.0] - 2026-11-15

### Adicionado
- Importação do Rastro como plugin próprio: consentimento (LGPD, aceite
  automático e básico), Consent Mode v2, GTM, GA4, Google Ads, Meta,
  TikTok, OpenAI Ads e PostHog fora do caminho crítico, eventos da loja,
  origem da visita no pedido e relatórios de venda por origem (CSV e Excel).
