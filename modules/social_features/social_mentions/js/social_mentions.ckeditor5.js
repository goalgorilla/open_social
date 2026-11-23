/**
 * @file
 * CKEditor 5 mentions that keep the Open Social mention token as stored text.
 */

((drupalSettings, CKEditor5) => {
  const MARKER = '@';

  /**
   * Suggests people after "@" and stores each mention as its token.
   *
   * A mention carries its exact source token in its id ("@" + token), so a
   * token loaded from the database is written back unchanged on save.
   */
  class SocialMention extends CKEditor5.core.Plugin {
    static get requires() {
      return [CKEditor5.mention.Mention];
    }

    static get pluginName() {
      return 'SocialMention';
    }

    constructor(editor) {
      super(editor);
      this.settings = editor.config.get('socialMention');
      this.names = { ...(drupalSettings.socialMentions?.names || {}) };

      // MentionUI reads its feeds in init(), which runs after all constructors.
      editor.config.set('mention.feeds', [
        ...(editor.config.get('mention.feeds') || []),
        {
          marker: MARKER,
          minimumCharacters: 1,
          feed: (query) => this.fetchPeople(query),
          itemRenderer: (item) => {
            const element = document.createElement('span');
            element.className = 'mention__item';
            element.innerHTML = item.html;
            return element;
          },
        },
      ]);
    }

    afterInit() {
      // Runs after DrupalHtmlEngine::init() has set the processor's writer.
      // The clipboard keeps the unwrapped processor (editor.data.htmlProcessor).
      const { data } = this.editor;
      const processor = data.processor;
      const wrapped = Object.create(processor);
      wrapped.toView = (html) => this.tokensToMentions(processor.toView(html));
      wrapped.toData = (fragment) =>
        processor.toData(this.mentionsToTokens(fragment));
      data.processor = wrapped;
    }

    fetchPeople(query) {
      const url = `${this.settings.url}?term=${encodeURIComponent(query)}`;
      return fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
        .then((response) => (response.ok ? response.json() : []))
        .then((people) =>
          people.map((person) => {
            const token = this.tokenFor(person);
            // Lets a new mention survive a Source editing round trip.
            this.names[token] = person.value;
            return {
              id: MARKER + token,
              text: person.value,
              html: person.html_item,
            };
          }),
        )
        .catch(() => []);
    }

    // Same rule as markupMentionItem() in social_mentions.js.
    tokenFor(person) {
      const { prefix, suffix, suggestionsFormat } = this.settings;
      const byProfile =
        suggestionsFormat === 'full_name' ||
        (suggestionsFormat === 'all' && person.profile_id);
      return prefix + (byProfile ? person.profile_id : person.value) + suffix;
    }

    isStorableToken(token) {
      const { prefix, suffix } = this.settings;
      return (
        Object.hasOwn(this.names, token) ||
        (token.startsWith(prefix) && token.endsWith(suffix))
      );
    }

    createWriter() {
      return new CKEditor5.engine.ViewUpcastWriter(this.editor.data.viewDocument);
    }

    tokensToMentions(fragment) {
      // Longest first, so "@john" wins over "@jo" at the same position. A token
      // without a name stays text: an empty mention is dropped on save.
      const tokens = Object.keys(this.names)
        .filter((token) => this.names[token])
        .sort((a, b) => b.length - a.length);
      if (!tokens.length) {
        return fragment;
      }
      const pattern = new RegExp(
        tokens.map((token) => token.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'),
        'g',
      );
      const writer = this.createWriter();
      const textNodes = [];
      Array.from(
        writer.createRangeIn(fragment).getWalker({ ignoreElementEnd: true }),
      ).forEach(({ item }) => {
        if (item.is('$textProxy')) {
          textNodes.push(item.textNode);
        }
      });

      textNodes.forEach((textNode) => {
        const nodes = [];
        let last = 0;
        Array.from(textNode.data.matchAll(pattern)).forEach((match) => {
          nodes.push(writer.createText(textNode.data.slice(last, match.index)));
          nodes.push(
            writer.createElement(
              'span',
              { class: 'mention', 'data-mention': MARKER + match[0] },
              writer.createText(this.names[match[0]]),
            ),
          );
          last = match.index + match[0].length;
        });
        if (!nodes.length) {
          return;
        }
        nodes.push(writer.createText(textNode.data.slice(last)));

        const { parent } = textNode;
        const { index } = textNode;
        writer.remove(textNode);
        writer.insertChild(
          index,
          nodes.filter((node) => !node.is('$text') || node.data !== ''),
          parent,
        );
      });

      return fragment;
    }

    mentionsToTokens(fragment) {
      const writer = this.createWriter();
      const mentions = [];
      Array.from(
        writer.createRangeIn(fragment).getWalker({ ignoreElementEnd: true }),
      ).forEach(({ item }) => {
        if (
          item.is('element', 'span') &&
          item.hasClass('mention') &&
          item.hasAttribute('data-mention')
        ) {
          mentions.push(item);
        }
      });

      mentions.forEach((element) => {
        const token = element.getAttribute('data-mention').slice(MARKER.length);
        if (!this.isStorableToken(token)) {
          return;
        }
        const { parent } = element;
        const { index } = element;
        writer.remove(element);
        writer.insertChild(index, writer.createText(token), parent);
      });

      return fragment;
    }
  }

  CKEditor5.socialMention = { SocialMention };
})(drupalSettings, CKEditor5);
