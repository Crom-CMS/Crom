/**
 * GraphiQL-style explorer (no CDN / no React): query editor with syntax
 * highlighting, variables, auth token, run, formatted results, schema docs.
 */
(function () {
  var KEYWORDS = /\b(query|mutation|subscription|fragment|on|true|false|null)\b/g;
  var TYPES = /\b([A-Z][A-Za-z0-9_]*)\b/g;
  var FIELDS = /\b([a-z_][A-Za-z0-9_]*)\b/g;
  var STRINGS = /"(?:\\.|[^"\\])*"/g;
  var COMMENTS = /#[^\n]*/g;
  var NUMBERS = /\b\d+(?:\.\d+)?\b/g;

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    if (attrs) {
      Object.keys(attrs).forEach(function (k) {
        if (k === 'className') node.className = attrs[k];
        else if (k === 'text') node.textContent = attrs[k];
        else if (k === 'html') node.innerHTML = attrs[k];
        else if (k.slice(0, 2) === 'on') node.addEventListener(k.slice(2).toLowerCase(), attrs[k]);
        else node.setAttribute(k, attrs[k]);
      });
    }
    (children || []).forEach(function (c) {
      if (c) node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    });
    return node;
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  function highlightGraphql(src) {
    var tokens = [];
    var i = 0;
    var text = String(src);

    function pushPlain(end) {
      if (end > i) tokens.push({ t: 'plain', v: text.slice(i, end) });
      i = end;
    }

    while (i < text.length) {
      if (text[i] === '#') {
        var nl = text.indexOf('\n', i);
        if (nl < 0) nl = text.length;
        pushPlain(i);
        tokens.push({ t: 'comment', v: text.slice(i, nl) });
        i = nl;
        continue;
      }
      if (text[i] === '"') {
        var m = text.slice(i).match(/^"(?:\\.|[^"\\])*"/);
        if (m) {
          pushPlain(i);
          tokens.push({ t: 'string', v: m[0] });
          i += m[0].length;
          continue;
        }
      }
      var rest = text.slice(i);
      var kw = rest.match(/^(query|mutation|subscription|fragment|on|true|false|null)\b/);
      if (kw) {
        pushPlain(i);
        tokens.push({ t: 'keyword', v: kw[0] });
        i += kw[0].length;
        continue;
      }
      var num = rest.match(/^\d+(?:\.\d+)?\b/);
      if (num) {
        pushPlain(i);
        tokens.push({ t: 'number', v: num[0] });
        i += num[0].length;
        continue;
      }
      var typ = rest.match(/^[A-Z][A-Za-z0-9_]*/);
      if (typ) {
        pushPlain(i);
        tokens.push({ t: 'type', v: typ[0] });
        i += typ[0].length;
        continue;
      }
      var fld = rest.match(/^[a-z_][A-Za-z0-9_]*/);
      if (fld) {
        pushPlain(i);
        tokens.push({ t: 'field', v: fld[0] });
        i += fld[0].length;
        continue;
      }
      i += 1;
    }
    pushPlain(text.length);

    return tokens
      .map(function (tok) {
        if (tok.t === 'plain') return escapeHtml(tok.v);
        return '<span class="gql-' + tok.t + '">' + escapeHtml(tok.v) + '</span>';
      })
      .join('');
  }

  function highlightJson(src) {
    try {
      src = JSON.stringify(JSON.parse(src), null, 2);
    } catch (e) {}
    return escapeHtml(src)
      .replace(/("(?:\\.|[^"\\])*")(\s*:)/g, '<span class="gql-json-key">$1</span>$2')
      .replace(/:\s*("(?:\\.|[^"\\])*")/g, ': <span class="gql-string">$1</span>')
      .replace(/\b(true|false|null)\b/g, '<span class="gql-keyword">$1</span>')
      .replace(/\b(-?\d+(?:\.\d+)?)\b/g, '<span class="gql-number">$1</span>');
  }

  function syncHighlight(textarea, pre) {
    pre.innerHTML = highlightGraphql(textarea.value) + '\n';
    pre.scrollTop = textarea.scrollTop;
    pre.scrollLeft = textarea.scrollLeft;
  }

  function mount(root) {
    var endpoint = root.getAttribute('data-endpoint') || '/graphql';
    var schemaTypes = null;
    var docsStack = [];

    var query = el('textarea', {
      className: 'crom-gql-query',
      spellcheck: 'false',
      text: '# Welcome — press Run (⌘↵)\n{\n  sites {\n    handle\n    name\n  }\n}\n',
    });
    var queryPre = el('pre', { className: 'crom-gql-highlight', 'aria-hidden': 'true' });
    var queryWrap = el('div', { className: 'crom-gql-editor' }, [queryPre, query]);

    var variables = el('textarea', {
      className: 'crom-gql-vars',
      spellcheck: 'false',
      text: '{\n}\n',
    });
    var token = el('input', {
      className: 'crom-gql-token',
      type: 'password',
      placeholder: 'API token (crom_…)',
      autocomplete: 'off',
    });
    var result = el('pre', { className: 'crom-gql-result' });
    var status = el('div', { className: 'crom-gql-status', text: endpoint });
    var docsBody = el('div', { className: 'crom-gql-docs-body' });
    var docsTitle = el('div', { className: 'crom-gql-docs-title', text: 'Schema' });
    var docsBack = el('button', {
      className: 'crom-gql-docs-back',
      type: 'button',
      text: '← Back',
      onClick: function () {
        if (docsStack.length > 1) {
          docsStack.pop();
          renderDocs(docsStack[docsStack.length - 1]);
        }
      },
    });

    function authHeaders() {
      var headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      };
      var t = (token.value || '').trim();
      if (t) headers.Authorization = 'Bearer ' + t;
      return headers;
    }

    function run() {
      status.textContent = 'Running…';
      var vars = {};
      try {
        vars = JSON.parse(variables.value || '{}');
      } catch (e) {
        result.innerHTML = highlightJson(
          JSON.stringify({ errors: [{ message: 'Invalid variables JSON: ' + e.message }] }, null, 2)
        );
        status.textContent = 'Variables error';
        return;
      }
      fetch(endpoint, {
        method: 'POST',
        headers: authHeaders(),
        credentials: 'same-origin',
        body: JSON.stringify({ query: query.value, variables: vars }),
      })
        .then(function (r) {
          status.textContent = r.status + ' ' + r.statusText;
          return r.json();
        })
        .then(function (json) {
          result.innerHTML = highlightJson(JSON.stringify(json));
        })
        .catch(function (err) {
          status.textContent = 'Network error';
          result.textContent = String(err);
        });
    }

    function loadSchema() {
      docsBody.textContent = 'Loading schema…';
      fetch(endpoint, {
        method: 'POST',
        headers: authHeaders(),
        credentials: 'same-origin',
        body: JSON.stringify({
          query:
            'query IntrospectionQuery { __schema { queryType { name } mutationType { name } types { kind name description fields(includeDeprecated:true) { name description args { name type { ...TypeRef } } type { ...TypeRef } } enumValues { name description } possibleTypes { name } } } } fragment TypeRef on __Type { kind name ofType { kind name ofType { kind name ofType { kind name } } } }',
        }),
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (json) {
          if (json.errors) {
            docsBody.textContent = (json.errors[0] && json.errors[0].message) || 'Introspection failed (token or introspection disabled).';
            return;
          }
          schemaTypes = {};
          (json.data.__schema.types || []).forEach(function (t) {
            if (t.name && t.name.indexOf('__') !== 0) schemaTypes[t.name] = t;
          });
          docsStack = ['__root'];
          renderDocs('__root');
        })
        .catch(function (err) {
          docsBody.textContent = String(err);
        });
    }

    function typeLabel(t) {
      if (!t) return 'Unknown';
      if (t.kind === 'NON_NULL') return typeLabel(t.ofType) + '!';
      if (t.kind === 'LIST') return '[' + typeLabel(t.ofType) + ']';
      return t.name || 'Unknown';
    }

    function namedType(t) {
      while (t && (t.kind === 'NON_NULL' || t.kind === 'LIST')) t = t.ofType;
      return t && t.name;
    }

    function renderDocs(key) {
      docsBack.style.display = docsStack.length > 1 ? '' : 'none';
      docsBody.innerHTML = '';
      if (!schemaTypes) {
        docsBody.textContent = 'No schema loaded.';
        return;
      }

      if (key === '__root') {
        docsTitle.textContent = 'Schema';
        ['Query', 'Mutation'].forEach(function (name) {
          if (!schemaTypes[name]) return;
          docsBody.appendChild(
            el('button', {
              className: 'crom-gql-docs-link',
              type: 'button',
              text: name,
              onClick: function () {
                docsStack.push(name);
                renderDocs(name);
              },
            })
          );
        });
        var list = Object.keys(schemaTypes)
          .filter(function (n) {
            return n !== 'Query' && n !== 'Mutation';
          })
          .sort();
        docsBody.appendChild(el('div', { className: 'crom-gql-docs-section', text: 'All types' }));
        list.forEach(function (name) {
          docsBody.appendChild(
            el('button', {
              className: 'crom-gql-docs-link',
              type: 'button',
              text: name + ' · ' + schemaTypes[name].kind,
              onClick: function () {
                docsStack.push(name);
                renderDocs(name);
              },
            })
          );
        });
        return;
      }

      var type = schemaTypes[key];
      if (!type) {
        docsBody.textContent = 'Type not found.';
        return;
      }
      docsTitle.textContent = type.name;
      if (type.description) {
        docsBody.appendChild(el('p', { className: 'crom-gql-docs-desc', text: type.description }));
      }
      (type.fields || []).forEach(function (f) {
        var row = el('div', { className: 'crom-gql-docs-field' });
        var target = namedType(f.type);
        row.appendChild(
          el('button', {
            className: 'crom-gql-docs-link',
            type: 'button',
            text: f.name + ': ' + typeLabel(f.type),
            onClick: function () {
              if (target && schemaTypes[target]) {
                docsStack.push(target);
                renderDocs(target);
              }
            },
          })
        );
        if (f.description) {
          row.appendChild(el('div', { className: 'crom-gql-docs-desc', text: f.description }));
        }
        docsBody.appendChild(row);
      });
      (type.enumValues || []).forEach(function (v) {
        docsBody.appendChild(el('div', { className: 'crom-gql-docs-field', text: v.name }));
      });
      (type.possibleTypes || []).forEach(function (p) {
        docsBody.appendChild(
          el('button', {
            className: 'crom-gql-docs-link',
            type: 'button',
            text: p.name,
            onClick: function () {
              docsStack.push(p.name);
              renderDocs(p.name);
            },
          })
        );
      });
    }

    query.addEventListener('input', function () {
      syncHighlight(query, queryPre);
    });
    query.addEventListener('scroll', function () {
      queryPre.scrollTop = query.scrollTop;
      queryPre.scrollLeft = query.scrollLeft;
    });
    syncHighlight(query, queryPre);

    var runBtn = el('button', { className: 'crom-gql-run', type: 'button', text: 'Run', onClick: run });
    var docsBtn = el('button', {
      className: 'crom-gql-docs-toggle',
      type: 'button',
      text: 'Docs',
      onClick: function () {
        root.classList.toggle('crom-gql-docs-open');
        if (!schemaTypes) loadSchema();
      },
    });

    document.addEventListener('keydown', function (e) {
      if ((e.metaKey || e.ctrlKey) && e.key === 'Enter' && root.contains(document.activeElement)) {
        e.preventDefault();
        run();
      }
    });

    root.appendChild(
      el('div', { className: 'crom-gql' }, [
        el('div', { className: 'crom-gql-toolbar' }, [
          el('label', { className: 'crom-gql-label', text: 'Token' }),
          token,
          runBtn,
          docsBtn,
          status,
        ]),
        el('div', { className: 'crom-gql-main' }, [
          el('div', { className: 'crom-gql-panes' }, [
            el('div', { className: 'crom-gql-left' }, [
              el('div', { className: 'crom-gql-pane-title', text: 'Query' }),
              queryWrap,
              el('div', { className: 'crom-gql-pane-title', text: 'Variables' }),
              variables,
            ]),
            el('div', { className: 'crom-gql-right' }, [
              el('div', { className: 'crom-gql-pane-title', text: 'Response' }),
              result,
            ]),
          ]),
          el('aside', { className: 'crom-gql-docs' }, [
            el('div', { className: 'crom-gql-docs-header' }, [docsBack, docsTitle]),
            docsBody,
          ]),
        ]),
      ])
    );
  }

  function boot() {
    var root = document.getElementById('crom-graphiql');
    if (root) mount(root);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
