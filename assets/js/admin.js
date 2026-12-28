/**
 * CEdu WP Analytics: tabelas com filtros, exportação em lotes e gráficos.
 *
 * JavaScript puro, sem jQuery. Todo texto vindo do servidor entra com textContent.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */
( function () {
	'use strict';

	var cfg = window.ceduWpa;
	if ( ! cfg ) {
		return;
	}
	var T = cfg.textos || {};

	/* ---------- utilidades ---------- */

	function el( tag, atributos, filhos ) {
		var no = document.createElement( tag );
		Object.keys( atributos || {} ).forEach( function ( chave ) {
			var valor = atributos[ chave ];
			if ( null === valor || undefined === valor || false === valor ) {
				return;
			}
			if ( 'texto' === chave ) {
				no.textContent = valor;
			} else if ( 'classe' === chave ) {
				no.className = valor;
			} else if ( 0 === chave.indexOf( 'on' ) ) {
				no.addEventListener( chave.slice( 2 ), valor );
			} else {
				no.setAttribute( chave, true === valor ? '' : valor );
			}
		} );
		( filhos || [] ).forEach( function ( filho ) {
			if ( filho ) {
				no.appendChild( 'string' === typeof filho ? document.createTextNode( filho ) : filho );
			}
		} );
		return no;
	}

	function formatar( texto ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		return String( texto ).replace( /%(\d)\$s/g, function ( _, n ) {
			return args[ n - 1 ];
		} );
	}

	var numeroBR = new Intl.NumberFormat( 'pt-BR' );
	var decimalBR = new Intl.NumberFormat( 'pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 2 } );

	function api( caminho, opcoes ) {
		opcoes = opcoes || {};
		var url = cfg.rest + caminho;
		var params = opcoes.params || {};
		params._wpnonce = cfg.nonce;
		url += ( url.indexOf( '?' ) > -1 ? '&' : '?' ) + new URLSearchParams( params ).toString();

		var init = {
			method: opcoes.metodo || 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce, Accept: 'application/json' },
		};
		if ( opcoes.corpo ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( opcoes.corpo );
		}
		return fetch( url, init ).then( function ( resposta ) {
			return resposta.json().catch( function () {
				return {};
			} ).then( function ( json ) {
				if ( ! resposta.ok ) {
					var erro = new Error( ( json && json.message ) || resposta.statusText );
					erro.status = resposta.status;
					throw erro;
				}
				return json;
			} );
		} );
	}

	function celula( coluna, valor ) {
		if ( null === valor || undefined === valor || '' === valor ) {
			return el( 'span', { classe: 'cwpa-nulo', texto: '—' } );
		}
		switch ( coluna.tipo ) {
			case 'bool':
				return el( 'span', { classe: valor ? 'cwpa-sim' : 'cwpa-nao', texto: valor ? T.sim : T.nao } );
			case 'selo':
				return el( 'span', { classe: 'cwpa-selo cwpa-selo-ok', texto: String( valor ) } );
			case 'numero':
				// Ids, anos e códigos (IBGE, id na fonte) sem separador de milhar: 2026, não 2.026.
				if ( /^(id|ano|.*_id|.*ibge.*)$/.test( coluna.id ) ) {
					return document.createTextNode( String( valor ) );
				}
				return document.createTextNode( numeroBR.format( valor ) );
			case 'decimal':
				return document.createTextNode( decimalBR.format( valor ) );
			case 'data':
				var m = String( valor ).match( /^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2}))?/ );
				return document.createTextNode( m ? m[ 3 ] + '/' + m[ 2 ] + '/' + m[ 1 ] + ( m[ 4 ] ? ' ' + m[ 4 ] + ':' + m[ 5 ] : '' ) : String( valor ) );
			case 'url':
				var texto = String( valor );
				if ( /^https?:\/\//i.test( texto ) ) {
					return el( 'a', { href: texto, target: '_blank', rel: 'noopener noreferrer', texto: texto } );
				}
				return document.createTextNode( texto );
			default:
				return document.createTextNode( 'object' === typeof valor ? JSON.stringify( valor ) : String( valor ) );
		}
	}

	/* ---------- tabela ---------- */

	function Tabela( raiz, def ) {
		this.raiz = raiz;
		this.def = def;
		this.filtros = {};
		try {
			this.filtros = JSON.parse( raiz.dataset.filtros || '{}' ) || {};
		} catch ( e ) {
			this.filtros = {};
		}
		this.ordem = def.ordem;
		this.direcao = def.direcao;
		// Relatório salvo aberto pela tela Relatórios: filtros, ordem e colunas dele.
		this.relatorio = cfg.relatorio && cfg.relatorio.lista === def.id ? cfg.relatorio : null;
		if ( this.relatorio ) {
			this.filtros = Object.assign( {}, this.relatorio.filtros );
			this.ordem = this.relatorio.ordem || this.ordem;
			this.direcao = this.relatorio.direcao || this.direcao;
		}
		this.pagina = 1;
		this.porPagina = 25;
		this.total = 0;
		this.pedido = 0;
		this.montar();
		this.carregar();
		if ( this.relatorio ) {
			this.raiz.insertBefore( el( 'p', { classe: 'cwpa-relatorio-aberto' }, [
				el( 'strong', { texto: T.relatorio + ': ' } ),
				this.relatorio.nome + ' · ',
				el( 'a', { href: cfg.relatorios_url, texto: T.ver_relatorios } ),
			] ), this.raiz.firstChild );
			var alvo = this.raiz.closest( '.cwpa-cartao' ) || this.raiz;
			window.setTimeout( function () {
				alvo.scrollIntoView( { block: 'start' } );
			}, 300 );
		}
	}

	Tabela.prototype.colunasVisiveis = function () {
		return this.def.colunas.filter( function ( c ) {
			return c.visivel;
		} );
	};

	Tabela.prototype.montar = function () {
		var self = this;
		this.raiz.textContent = '';

		var barra = el( 'div', { classe: 'cwpa-barra-filtros', role: 'search', 'aria-label': T.filtros + ': ' + this.def.titulo } );
		var espera;

		this.def.filtros.forEach( function ( f ) {
			var idCampo = 'cwpa-' + self.def.id + '-' + f.id;
			var campo;
			if ( 'select' === f.tipo ) {
				campo = el( 'select', { id: idCampo } );
				campo.appendChild( el( 'option', { value: '', texto: T.todos } ) );
				f.opcoes.forEach( function ( o ) {
					campo.appendChild( el( 'option', { value: o.valor, texto: o.rotulo } ) );
				} );
				campo.addEventListener( 'change', function () {
					self.definirFiltro( f.id, campo.value );
				} );
			} else {
				var tipo = 'busca' === f.tipo ? 'search' : ( 'minimo' === f.tipo ? 'number' : 'date' );
				campo = el( 'input', { id: idCampo, type: tipo, step: 'minimo' === f.tipo ? 'any' : null, min: 'minimo' === f.tipo ? '0' : null } );
				campo.addEventListener( 'input', function () {
					clearTimeout( espera );
					espera = setTimeout( function () {
						self.definirFiltro( f.id, campo.value );
					}, 'busca' === f.tipo ? 350 : 150 );
				} );
			}
			if ( self.filtros[ f.id ] ) {
				campo.value = self.filtros[ f.id ];
			}
			barra.appendChild( el( 'div', { classe: 'cwpa-filtro cwpa-filtro-' + f.tipo }, [ el( 'label', { for: idCampo, texto: f.rotulo } ), campo ] ) );
		} );

		var acoes = el( 'div', { classe: 'cwpa-filtro-acoes' } );
		if ( this.def.filtros.length ) {
			acoes.appendChild( el( 'button', {
				type: 'button',
				classe: 'button-link',
				texto: T.limpar,
				onclick: function () {
					barra.querySelectorAll( 'input, select' ).forEach( function ( c ) {
						c.value = '';
					} );
					self.filtros = {};
					self.pagina = 1;
					self.carregar();
				},
			} ) );
		}
		// Desabilitado enquanto a tabela carrega, para o diálogo mostrar o total já filtrado.
		this.botaoExportar = el( 'button', {
			type: 'button',
			classe: 'button button-primary cwpa-botao-exportar',
			texto: T.exportar,
			disabled: true,
			onclick: function () {
				abrirExportacao( self );
			},
		} );
		acoes.appendChild( this.botaoExportar );
		barra.appendChild( acoes );

		this.status = el( 'p', { classe: 'cwpa-status', role: 'status', 'aria-live': 'polite' } );
		this.tabela = el( 'table', { classe: 'widefat striped cwpa-tabela' } );
		this.cabeca = el( 'thead' );
		this.corpo = el( 'tbody' );
		this.tabela.appendChild( el( 'caption', { classe: 'screen-reader-text', texto: this.def.titulo } ) );
		this.tabela.appendChild( this.cabeca );
		this.tabela.appendChild( this.corpo );

		this.paginacao = el( 'div', { classe: 'cwpa-paginacao' } );

		this.raiz.appendChild( barra );
		this.raiz.appendChild( this.status );
		this.raiz.appendChild( el( 'div', { classe: 'cwpa-rolagem' }, [ this.tabela ] ) );
		this.raiz.appendChild( this.paginacao );
		this.montarCabecalho();
	};

	Tabela.prototype.montarCabecalho = function () {
		var self = this;
		var linha = el( 'tr' );
		this.colunasVisiveis().forEach( function ( c ) {
			var ativa = self.ordem === c.id;
			var seta = ativa ? ( 'asc' === self.direcao ? ' ▲' : ' ▼' ) : '';
			var botao = el( 'button', {
				type: 'button',
				classe: 'cwpa-ordenar',
				title: T.ordenar,
				onclick: function () {
					if ( self.ordem === c.id ) {
						self.direcao = 'asc' === self.direcao ? 'desc' : 'asc';
					} else {
						self.ordem = c.id;
						self.direcao = [ 'numero', 'decimal', 'data', 'bool' ].indexOf( c.tipo ) > -1 ? 'desc' : 'asc';
					}
					self.pagina = 1;
					self.montarCabecalho();
					self.carregar();
				},
			}, [ c.rotulo, el( 'span', { 'aria-hidden': 'true', texto: seta } ) ] );
			linha.appendChild( el( 'th', {
				scope: 'col',
				classe: 'cwpa-col-' + c.tipo,
				'aria-sort': ativa ? ( 'asc' === self.direcao ? 'ascending' : 'descending' ) : null,
			}, [ botao ] ) );
		} );
		this.cabeca.textContent = '';
		this.cabeca.appendChild( linha );
	};

	Tabela.prototype.definirFiltro = function ( id, valor ) {
		if ( '' === valor ) {
			delete this.filtros[ id ];
		} else {
			this.filtros[ id ] = valor;
		}
		this.pagina = 1;
		this.carregar();
	};

	Tabela.prototype.carregar = function () {
		var self = this;
		var numero = ++this.pedido;
		this.raiz.classList.add( 'cwpa-ocupada' );
		this.botaoExportar.disabled = true;
		this.status.textContent = T.carregando;

		api( 'listas/' + this.def.id, {
			params: {
				filtros: JSON.stringify( this.filtros ),
				ordem: this.ordem,
				direcao: this.direcao,
				pagina: this.pagina,
				por_pagina: this.porPagina,
			},
		} ).then( function ( r ) {
			if ( numero !== self.pedido ) {
				return;
			}
			self.total = r.total;
			self.desenhar( r.linhas );
		} ).catch( function ( erro ) {
			if ( numero !== self.pedido ) {
				return;
			}
			self.corpo.textContent = '';
			self.status.textContent = T.erro + ' ' + erro.message;
		} ).then( function () {
			if ( numero === self.pedido ) {
				self.raiz.classList.remove( 'cwpa-ocupada' );
				self.botaoExportar.disabled = ! self.total;
				if ( self.relatorio && self.relatorio.exportar && self.total ) {
					self.relatorio.exportar = false;
					abrirExportacao( self );
				}
			}
		} );
	};

	Tabela.prototype.desenhar = function ( linhas ) {
		var self = this;
		var colunas = this.colunasVisiveis();
		this.corpo.textContent = '';

		if ( ! linhas.length ) {
			this.corpo.appendChild( el( 'tr', {}, [ el( 'td', { colspan: String( colunas.length ), classe: 'cwpa-vazio', texto: T.nenhum } ) ] ) );
		}
		linhas.forEach( function ( linha ) {
			var tr = el( 'tr' );
			colunas.forEach( function ( c ) {
				var conteudo = celula( c, linha[ c.id ] );
				if ( c.link && linha[ c.link ] && /^https?:\/\//i.test( linha[ c.link ] ) ) {
					conteudo = el( 'a', { href: linha[ c.link ], target: '_blank', rel: 'noopener', title: T.abrir_painel }, [ conteudo ] );
				}
				tr.appendChild( el( 'td', { classe: 'cwpa-col-' + c.tipo + ( c.link ? ' cwpa-col-principal' : '' ) }, [ conteudo ] ) );
			} );
			self.corpo.appendChild( tr );
		} );

		var inicio = this.total ? ( this.pagina - 1 ) * this.porPagina + 1 : 0;
		var fim = Math.min( this.total, this.pagina * this.porPagina );
		this.status.textContent = formatar( T.faixa, numeroBR.format( inicio ), numeroBR.format( fim ), numeroBR.format( this.total ) );
		this.desenharPaginacao();
	};

	Tabela.prototype.desenharPaginacao = function () {
		var self = this;
		var paginas = Math.max( 1, Math.ceil( this.total / this.porPagina ) );
		var idSel = 'cwpa-pp-' + this.def.id;
		var seletor = el( 'select', { id: idSel } );
		[ 25, 50, 100, 200 ].forEach( function ( n ) {
			seletor.appendChild( el( 'option', { value: String( n ), texto: String( n ), selected: n === self.porPagina } ) );
		} );
		seletor.addEventListener( 'change', function () {
			self.porPagina = parseInt( seletor.value, 10 );
			self.pagina = 1;
			self.carregar();
		} );

		this.paginacao.textContent = '';
		this.paginacao.appendChild( el( 'span', { classe: 'cwpa-por-pagina' }, [ el( 'label', { for: idSel, texto: T.por_pagina } ), seletor ] ) );
		this.paginacao.appendChild( el( 'span', { classe: 'cwpa-paginas' }, [
			el( 'button', {
				type: 'button',
				classe: 'button',
				texto: '‹ ' + T.anterior,
				disabled: this.pagina <= 1,
				onclick: function () {
					self.pagina--;
					self.carregar();
				},
			} ),
			el( 'span', { classe: 'cwpa-pagina-atual', texto: this.pagina + ' / ' + paginas } ),
			el( 'button', {
				type: 'button',
				classe: 'button',
				texto: T.proxima + ' ›',
				disabled: this.pagina >= paginas,
				onclick: function () {
					self.pagina++;
					self.carregar();
				},
			} ),
		] ) );
	};

	/* ---------- exportação ---------- */

	function abrirExportacao( tabela ) {
		var def = tabela.def;
		var dialogo = el( 'dialog', { classe: 'cwpa cwpa-dialogo', 'aria-labelledby': 'cwpa-dialogo-titulo' } );
		var form = el( 'form', { method: 'dialog' } );

		form.appendChild( el( 'h2', { id: 'cwpa-dialogo-titulo', texto: T.exportar_titulo + ': ' + def.titulo } ) );
		form.appendChild( el( 'p', { classe: 'cwpa-nota', texto: T.filtros_aplicados + ' (' + formatar( T.faixa, '1', numeroBR.format( tabela.total ), numeroBR.format( tabela.total ) ) + ')' } ) );

		var formatos = el( 'fieldset', {}, [ el( 'legend', { texto: T.formato } ) ] );
		var preset = tabela.relatorio;
		[ 'xlsx', 'csv' ].forEach( function ( f, i ) {
			formatos.appendChild( el( 'label', { classe: 'cwpa-opcao' }, [ el( 'input', { type: 'radio', name: 'formato', value: f, checked: preset ? f === preset.formato : 0 === i } ), ' ' + T[ f ] ] ) );
		} );
		form.appendChild( formatos );

		var caixas = [];
		var listaColunas = el( 'div', { classe: 'cwpa-colunas' } );
		def.colunas.forEach( function ( c ) {
			var publica = 'publico' === c.privacidade;
			var caixa = el( 'input', { type: 'checkbox', value: c.id, checked: preset ? preset.colunas.indexOf( c.id ) > -1 : publica || ( c.visivel && 'sensivel' !== c.privacidade ) } );
			caixa.dataset.privacidade = c.privacidade;
			caixas.push( caixa );
			var selo = publica ? null : el( 'span', { classe: 'cwpa-selo cwpa-selo-' + ( 'sensivel' === c.privacidade ? 'alerta' : 'aviso' ), texto: T[ c.privacidade ] || c.privacidade } );
			listaColunas.appendChild( el( 'label', { classe: 'cwpa-opcao' }, [ caixa, ' ' + c.rotulo + ' ', selo ] ) );
		} );
		var todas = el( 'button', {
			type: 'button',
			classe: 'button-link',
			texto: T.marcar_todas,
			onclick: function () {
				caixas.forEach( function ( c ) {
					c.checked = true;
				} );
				atualizarAviso();
			},
		} );
		var nenhuma = el( 'button', {
			type: 'button',
			classe: 'button-link',
			texto: T.desmarcar_todas,
			onclick: function () {
				caixas.forEach( function ( c ) {
					c.checked = false;
				} );
				atualizarAviso();
			},
		} );
		form.appendChild( el( 'fieldset', {}, [ el( 'legend', { texto: T.colunas } ), el( 'p', { classe: 'cwpa-atalhos' }, [ todas, ' · ', nenhuma ] ), listaColunas ] ) );

		var temPessoais = def.colunas.some( function ( c ) {
			return 'publico' !== c.privacidade;
		} );
		var anonimizar = el( 'input', { type: 'checkbox', name: 'anonimizar', checked: !! ( preset && preset.anonimizar ) } );
		if ( temPessoais ) {
			form.appendChild( el( 'label', { classe: 'cwpa-opcao cwpa-anonimizar' }, [ anonimizar, ' ' + T.anonimizar ] ) );
		}
		var aviso = el( 'p', { classe: 'cwpa-aviso-pessoais', hidden: true, texto: T.aviso_pessoais } );
		form.appendChild( aviso );

		function atualizarAviso() {
			var marcouPessoal = caixas.some( function ( c ) {
				return c.checked && 'publico' !== c.dataset.privacidade;
			} );
			aviso.hidden = ! marcouPessoal || anonimizar.checked;
		}
		listaColunas.addEventListener( 'change', atualizarAviso );
		atualizarAviso();
		anonimizar.addEventListener( 'change', atualizarAviso );

		function colunasMarcadas() {
			return caixas.filter( function ( c ) {
				return c.checked;
			} ).map( function ( c ) {
				return c.value;
			} );
		}

		var nome = el( 'input', { type: 'text', id: 'cwpa-relatorio-nome', maxlength: '120', value: preset ? preset.nome : '' } );
		var statusSalvar = el( 'span', { classe: 'cwpa-status', role: 'status', 'aria-live': 'polite' } );
		var salvar = el( 'button', {
			type: 'button',
			classe: 'button',
			texto: T.salvar_relatorio,
			onclick: function () {
				var colunas = colunasMarcadas();
				if ( ! nome.value.trim() ) {
					statusSalvar.textContent = T.nome_relatorio_vazio;
					nome.focus();
					return;
				}
				if ( ! colunas.length ) {
					statusSalvar.textContent = T.escolha_coluna;
					return;
				}
				salvar.disabled = true;
				statusSalvar.textContent = T.carregando;
				api( 'relatorios', {
					metodo: 'POST',
					corpo: {
						nome: nome.value.trim(),
						lista: def.id,
						formato: form.querySelector( 'input[name="formato"]:checked' ).value,
						filtros: JSON.stringify( tabela.filtros ),
						ordem: tabela.ordem,
						direcao: tabela.direcao,
						colunas: colunas,
						anonimizar: anonimizar.checked,
					},
				} ).then( function () {
					statusSalvar.textContent = T.relatorio_salvo + ' ';
					statusSalvar.appendChild( el( 'a', { href: cfg.relatorios_url, texto: T.ver_relatorios } ) );
				} ).catch( function ( erro ) {
					statusSalvar.textContent = T.falhou + ' ' + erro.message;
					salvar.disabled = false;
				} );
			},
		} );
		form.appendChild( el( 'fieldset', { classe: 'cwpa-salvar-relatorio' }, [
			el( 'legend', { texto: T.salvar_como_relatorio } ),
			el( 'p', { classe: 'cwpa-nota', texto: T.salvar_relatorio_nota } ),
			el( 'label', { for: 'cwpa-relatorio-nome', texto: T.nome_relatorio } ),
			' ', nome, ' ', salvar, ' ', statusSalvar,
		] ) );

		var progresso = el( 'progress', { max: '100', value: '0', hidden: true } );
		var status = el( 'p', { classe: 'cwpa-status', role: 'status', 'aria-live': 'polite' } );
		form.appendChild( progresso );
		form.appendChild( status );

		var gerar = el( 'button', { type: 'submit', classe: 'button button-primary', value: 'gerar', texto: T.gerar } );
		var fechar = el( 'button', { type: 'button', classe: 'button', texto: T.cancelar, onclick: function () {
			dialogo.close();
		} } );
		form.appendChild( el( 'div', { classe: 'cwpa-dialogo-acoes' }, [ fechar, gerar ] ) );

		var cancelado = false;
		form.addEventListener( 'submit', function ( evento ) {
			evento.preventDefault();
			var colunas = colunasMarcadas();
			if ( ! colunas.length ) {
				status.textContent = T.escolha_coluna;
				return;
			}
			gerar.disabled = true;
			form.querySelectorAll( 'fieldset, .cwpa-anonimizar input' ).forEach( function ( f ) {
				f.disabled = true;
			} );
			progresso.hidden = false;
			status.textContent = T.carregando;

			api( 'exportacoes', {
				metodo: 'POST',
				corpo: {
					lista: def.id,
					formato: form.querySelector( 'input[name="formato"]:checked' ).value,
					filtros: JSON.stringify( tabela.filtros ),
					ordem: tabela.ordem,
					direcao: tabela.direcao,
					colunas: colunas,
					anonimizar: anonimizar.checked,
				},
			} ).then( function ( r ) {
				return lote( r.id, r.total );
			} ).catch( function ( erro ) {
				status.textContent = T.falhou + ' ' + erro.message;
				gerar.disabled = false;
			} );
		} );

		function lote( id, total ) {
			if ( cancelado ) {
				return null;
			}
			return api( 'exportacoes/' + id + '/lote', { metodo: 'POST' } ).then( function ( r ) {
				var feito = r.total ? Math.round( 100 * r.processadas / r.total ) : 100;
				progresso.value = feito;
				status.textContent = formatar( T.progresso, numeroBR.format( r.processadas ), numeroBR.format( r.total || total ) );
				if ( ! r.concluida ) {
					return lote( id, total );
				}
				progresso.value = 100;
				status.textContent = T.pronto + ' ';
				status.appendChild( el( 'a', { href: r.url, texto: T.baixar_de_novo } ) );
				fechar.textContent = T.fechar;
				window.location.href = r.url;
				return null;
			} );
		}

		dialogo.addEventListener( 'close', function () {
			cancelado = true;
			dialogo.remove();
		} );

		dialogo.appendChild( form );
		document.body.appendChild( dialogo );
		dialogo.showModal();
	}

	/* ---------- gráficos ---------- */

	function graficos() {
		if ( ! window.Chart ) {
			return;
		}
		var cores = [ '#0096ff', '#fb9a00', '#43b000', '#062e6b' ];
		document.querySelectorAll( 'canvas[data-grafico]' ).forEach( function ( canvas ) {
			var g = ( cfg.graficos || {} )[ canvas.dataset.grafico ];
			if ( ! g ) {
				return;
			}
			new window.Chart( canvas, {
				type: g.tipo,
				data: {
					labels: g.rotulos,
					datasets: g.series.map( function ( s, i ) {
						return {
							label: s.rotulo,
							data: s.valores,
							backgroundColor: cores[ i % cores.length ],
							borderColor: cores[ i % cores.length ],
							borderRadius: 3,
							maxBarThickness: 36,
						};
					} ),
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					plugins: { legend: { display: g.series.length > 1 } },
					scales: {
						x: { grid: { display: false } },
						y: { beginAtZero: true, ticks: { precision: 0 } },
					},
				},
			} );
		} );
	}

	/* ---------- ações avulsas ---------- */

	// Rotas que um botão data-cwpa-acao pode chamar, com as mensagens de andamento e conclusão.
	var ACOES = {
		wporg: [ 'consultando', 'consultado' ],
		'campanhas/reindexar': [ 'reindexando', 'reindexado' ],
		'midia/varrer': [ 'varrendo', 'varrido' ],
		'seguranca/arquivos': [ 'verificando', 'verificado' ],
		'google/testar': [ 'testando', 'testado' ],
		'google/coletar': [ 'coletando', 'coletado' ],
		'formacao/atualizar': [ 'lendoMoodle', 'lidoMoodle' ],
		'downloads/encurtar-ips': [ 'encurtando', 'encurtado' ],
	};

	function acoes() {
		document.querySelectorAll( '[data-cwpa-acao]' ).forEach( function ( botao ) {
			var rota = botao.dataset.cwpaAcao;
			var textos = ACOES[ rota ];
			var status = botao.parentNode.querySelector( '.cwpa-acao-status' );
			if ( ! textos || ! status ) {
				return;
			}
			botao.addEventListener( 'click', function () {
				if ( botao.dataset.cwpaConfirmar && ! window.confirm( botao.dataset.cwpaConfirmar ) ) {
					return;
				}
				botao.disabled = true;
				status.textContent = T[ textos[ 0 ] ];
				api( rota, { metodo: 'POST' } ).then( function () {
					status.textContent = T[ textos[ 1 ] ];
					window.location.reload();
				} ).catch( function ( erro ) {
					status.textContent = T.erro + ' ' + erro.message;
					botao.disabled = false;
				} );
			} );
		} );
	}

	/* ---------- início ---------- */

	function iniciar() {
		document.querySelectorAll( '.cwpa-lista[data-lista]' ).forEach( function ( raiz ) {
			var def = ( cfg.listas || {} )[ raiz.dataset.lista ];
			if ( def ) {
				new Tabela( raiz, def ); // eslint-disable-line no-new
			}
		} );
		graficos();
		acoes();
		document.querySelectorAll( '[data-cwpa-confirmar]:not([data-cwpa-acao])' ).forEach( function ( botao ) {
			botao.addEventListener( 'click', function ( evento ) {
				if ( ! window.confirm( botao.dataset.cwpaConfirmar ) ) {
					evento.preventDefault();
				}
			} );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', iniciar );
	} else {
		iniciar();
	}
}() );
