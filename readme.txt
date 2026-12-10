=== CEdu WP Analytics ===
Contributors: alxmqsjr
Tags: analytics, dashboard, export, xlsx, csv
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Painel de dados do portal para administradores, com gráficos, tabelas filtráveis e download de qualquer recorte em XLSX ou CSV.

== Description ==

O CEdu WP Analytics reúne num só painel os números do portal. Cada tela tem indicadores, gráficos com a tabela de dados ao lado e listas com filtros, ordenação e o botão "Exportar", que gera o recorte visível em XLSX (com aba de metadados) ou CSV.

Telas: Início (números e alertas), Usuários, Acervo, Campanhas, Instituições, Conteúdo (publicações e comentários), Mídia e downloads, Formulários, Segurança, Buscas e acessos (buscas, 404, redirecionamentos, Google Analytics 4 e Search Console), Relatórios, Plataforma (plugins, tema e ambiente) e Sobre. Acervo, Campanhas e Instituições vêm do perfil do Cemaden Educação (`includes/perfis/cemaden/`); o núcleo é genérico.

* Visível só para quem tem a capacidade `manage_options`, nas telas e na API.
* Só lê os dados do site. Exceções: a data do último login (meta de usuário própria) e o encurtamento dos IPs antigos do Download Monitor, que só roda quando um administrador clica e confirma.
* Nomes e e-mails aparecem nas tabelas; CPF, gênero, raça/cor, telefone, IP e navegador nunca aparecem na tela.
* Exportação em lotes, sem arquivos no disco: as partes ficam no banco por até duas horas. Proteção contra fórmulas em CSV.
* Registro de exportações (quem, quando, lista, filtros, colunas, linhas, anonimizada ou não) e relatórios salvos, compartilhados entre os administradores.
* Exportação anonimizada: remove as colunas pessoais e troca identificadores por códigos estáveis.
* Integração com as ferramentas de privacidade do WordPress (exportar e apagar dados pessoais).
* Sem CDN e sem Composer: as bibliotecas vêm dentro do plugin.

Autor: Alexandre Marques — alxmqsjr@gmail.com — https://github.com/alxmqsjr

= Serviços externos =

Uma vez por dia (e quando o administrador clica em "Consultar o wordpress.org agora"), o plugin consulta a API pública do diretório de plugins do WordPress.org (https://api.wordpress.org/plugins/info/1.2/) para saber a data da última versão de cada plugin instalado. É enviado apenas o slug de cada plugin. Plugins que declaram outro servidor de atualização (cabeçalho Update URI) não são consultados. Termos: https://wordpress.org/about/privacy/

Duas vezes por dia, junto com a verificação de atualizações do WordPress, o plugin consulta a lista de tags do repositório na API do GitHub (https://api.github.com/repos/alxmqsjr/cedu-wp-analytics/tags) para saber se há versão nova. Ao abrir "Ver detalhes", lê o readme.txt da versão em https://raw.githubusercontent.com; ao atualizar, baixa o pacote de https://github.com. Não são enviados dados do site. Termos: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement

Se o administrador configurar uma conta de serviço do Google (constantes no `wp-config.php`), o plugin consulta uma vez por dia a Google Analytics Data API (https://analyticsdata.googleapis.com) e a Search Console API (https://www.googleapis.com/webmasters/v3/), e pede o token de acesso a https://oauth2.googleapis.com. São enviados só o id da propriedade, o endereço do site e o período; os dados voltam agregados por dia. Sem essas constantes, nada é enviado ao Google. Termos: https://policies.google.com/privacy

== Installation ==

1. Envie a pasta `cedu-wp-analytics` para `wp-content/plugins/` (pelo FileZilla) ou o zip em Plugins › Adicionar plugin › Enviar plugin. A pasta deve se chamar `cedu-wp-analytics`.
2. Ative o plugin em Plugins.
3. Acesse o menu "CEdu Analytics".

== Frequently Asked Questions ==

= Onde ficam os arquivos exportados? =

Em lugar nenhum do servidor. O arquivo é montado na hora do download a partir de partes temporárias guardadas no banco, que são apagadas em até duas horas.

= O que acontece ao desinstalar? =

As tabelas `cedu_wpa_*`, as options `cedu_wpa_*`, a meta de usuário `cedu_wpa_ultimo_login` e os eventos agendados do plugin são apagados. Nada mais é tocado.

= Como atualizar? =

Pelo painel, como qualquer plugin: cada tag vX.Y.Z do repositório no GitHub é uma versão, e a mais nova aparece em Painel › Atualizações. O cabeçalho `Update URI` aponta para o repositório, então o WordPress nunca troca este plugin por outro de mesmo nome no wordpress.org. As tabelas são atualizadas no primeiro acesso de um administrador.

== Changelog ==

= 1.0.0 =
* Fechamento: atualização pelo painel a partir das tags do repositório no GitHub e revisão geral. Plataforma depois de Relatórios e Sobre de volta como último menu. Instituições e Usuários mais rápidos. A desinstalação apaga também a tabela de relatórios e a carga do Google. Banco versão 6: removidos os dados guardados de recursos que saíram (fotos dos contadores, agregados do WP Activity Log).

= 0.8.0 =
* Formulários (Contact Form 7 pelo Flamingo, WPForms, erros do WP Mail SMTP), publicações e comentários em Conteúdo, glossário e eventos no Acervo, redirecionamentos em Buscas e acessos. Menus reduzidos: Mídia e downloads numa tela; Sobre dentro de Plataforma.

= 0.7.1 =
* Ajustes de navegação e leitura: menus reorganizados (Início, Buscas e acessos, Plataforma, Instituições), nomes e e-mails nas tabelas, links para os itens, alertas de privacidade no Início, mapas e contornos revistos, sem a seção de auditoria e incidentes.

= 0.7.0 =
* Relatórios salvos, módulo Privacidade (pedidos dos titulares, inventário de dados pessoais, exportações, retenções), encurtamento explícito do IP dos downloads antigos e integração com as ferramentas de privacidade do WordPress.

= 0.6.0 =
* Módulo Acessos: Google Analytics 4 e Search Console por conta de serviço, sem SDK, com coleta diária, histórico de 14 e 16 meses e oportunidades de busca.

= 0.5.0 =
* Módulos Segurança e Buscas e 404: logins sem IP, Wordfence, verificação de arquivos (núcleo, uploads, PHP recente), registro de auditoria do WP Activity Log com exportação dedicada de incidentes, buscas sem resultado e páginas não encontradas.

= 0.4.0 =
* Módulos Conteúdo, Mídia, Downloads e Acervo pedagógico: rascunhos parados, imagem destacada, termos sem uso, visualizações com fotos dos contadores, índice da biblioteca de mídia, Download Monitor sem robôs e sem IP, PDFs incorporados, Atividades da Rede, Jornadas, Midiateca, Notícias e Eventos.

= 0.3.0 =
* Módulos Usuários e Rede: cadastro, acesso, cargo, local pelas instituições, funil do cadastro à campanha, administradores com segundo fator; registro do último login. A tela não recebe mais colunas pessoais.

= 0.2.0 =
* Módulo Campanhas: índice normalizado das fontes de campanha, indicadores, comparação entre edições, mapa por UF e município, funil do interesse ao envio, preenchimento e qualidade dos dados; listas paginadas no banco.

= 0.1.0 =
* Primeira versão: Visão geral, Ambiente, Plugins e tema, Exportações e Sobre; motor de listas com filtros; exportação XLSX e CSV em lotes, com registro e anonimização.

== Third-party libraries ==

* Chart.js 4.6.3 — MIT — https://www.chartjs.org/ — `assets/vendor/chartjs/`
* SimpleXLSXGen 1.5.17 (Sergey Shuchkin) — MIT — https://github.com/shuchkin/simplexlsxgen — `includes/vendor/simplexlsxgen/`. Única alteração no arquivo original: a linha `defined( 'ABSPATH' ) || exit;` logo depois da declaração de namespace, para impedir o acesso direto.
* Lista de municípios brasileiros com coordenadas e código IBGE (Kelvin S. do Prado, kelvins/municipios-brasileiros) — MIT — `includes/geo/data/`
* Malha das UFs do mapa: simplificada a partir da malha territorial do IBGE (dados públicos), convertida para SVG pelo autor — `includes/geo/class-mapa-dados.php`

As licenças MIT são compatíveis com a GPLv2 ou posterior. Os textos estão nos arquivos de licença de cada pasta (LICENSE.md ou LICENSE-municipios.txt).
