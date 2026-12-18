<?php
/**
 * Plugin Check findings WordPress.Security.EscapeOutput.OutputNotEscaped and
 * ExceptionNotEscaped: markup from the plugin's own builders now passes through wp_kses() with
 * a fixed allowlist, numbers and text through esc_html(), and IB_Game_Exception messages are
 * escaped where they are thrown and printed without being escaped a second time.
 */
final class EscapingTest extends IB_Test_Case {

    public function test_markup_allowlist_has_no_script_style_or_event_handlers() {
        foreach ([IB_Kses::allowed(), IB_Kses::svg()] as $list) {
            foreach (['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'img', 'link', 'meta'] as $tag) {
                $this->assertArrayNotHasKey($tag, $list, "$tag must not be allowed");
            }
            foreach ($list as $tag => $attrs) {
                foreach (array_keys($attrs) as $attr) {
                    $this->assertDoesNotMatchRegularExpression('/^on/i', $attr, $tag . '[' . $attr . '] is an event handler');
                    $this->assertNotSame('src', $attr);
                    $this->assertNotSame('srcdoc', $attr);
                }
            }
        }
    }

    public function test_button_markup_survives_the_allowlist_unchanged() {
        $html = IB_UI::button('undock', 'Undock & go', ['to' => 5], 'ib-btn-alt', "Leave \"now\"?");
        $this->assertSame($html, wp_kses($html, IB_Kses::allowed()));
        $this->assertStringContainsString('data-confirm="Leave &quot;now&quot;?"', $html);
        $this->assertStringContainsString('>Undock &amp; go</button>', $html);
    }

    public function test_allowlist_strips_injected_script_and_handlers() {
        $dirty = '<span class="x" onclick="steal()">a</span><script>steal()</script><a href="javascript:steal()">b</a>';
        $clean = wp_kses($dirty, IB_Kses::allowed());
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_map_svg_survives_the_svg_allowlist() {
        $svg = '<line x1="1.0" y1="2.0" x2="3.0" y2="4.0" class="ib-e-oneway" marker-end="url(#ib-arrow)"/>'
            . '<a href="https://example.test/computer/?target=4"><circle cx="1.0" cy="2.0" r="4" class="ib-n"><title>Sector 4</title></circle>'
            . '<text x="7.0" y="-4.0" class="ib-lbl">4</text></a>';
        // kses writes a self-closing tag as " />"; otherwise nothing may change.
        $this->assertSame(str_replace('"/>', '" />', $svg), wp_kses($svg, IB_Kses::svg()));
    }

    public function test_admin_form_takes_options_and_escapes_them() {
        $html = IB_Admin::form_open('player_delete', ['confirm' => 'Delete "Bob" <now>?', 'style' => 'display:inline']);
        $this->assertStringNotContainsString('onsubmit', $html);
        $this->assertStringContainsString('data-confirm="Delete &quot;Bob&quot; &lt;now&gt;?"', $html);
        $this->assertSame($html, wp_kses($html, IB_Kses::allowed()));
    }

    public function test_exception_message_is_escaped_once_on_the_page() {
        $name = "Bob's <b>Bar</b> & Grill";
        try {
            throw new IB_Game_Exception(esc_html(sprintf('%s has nothing to sell.', $name)));
        } catch (IB_Game_Exception $e) {
            IB_UI::flash($e->type, $e->getMessage());
        }
        IB_UI::flash('success', 'Plain & simple <i>text</i>');
        $html = IB_UI::render_flashes();
        $this->assertStringContainsString('Bob&#039;s &lt;b&gt;Bar&lt;/b&gt; &amp; Grill has nothing to sell.', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('&amp;#039;', $html);
        $this->assertStringContainsString('Plain &amp; simple text', $html);
        $this->assertStringNotContainsString('<i>', $html);
    }

    /** Static check: every IB_Game_Exception is thrown with a literal or an esc_html() message. */
    public function test_every_game_exception_message_is_escaped_at_the_throw() {
        $bad = [];
        foreach (self::shipped_php_files() as $rel) {
            $toks = token_get_all(file_get_contents(self::root() . '/' . $rel));
            $n = count($toks);
            for ($i = 0; $i < $n; $i++) {
                if (!is_array($toks[$i]) || $toks[$i][0] !== T_NEW) continue;
                $j = $i + 1;
                while (is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) $j++;
                if (!is_array($toks[$j]) || $toks[$j][1] !== 'IB_Game_Exception') continue;
                $j++;
                while ($toks[$j] !== '(') $j++;
                $j++;
                while (is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) $j++;
                $first = $toks[$j];
                $next = $toks[$j + 1] ?? '';
                $ok = (is_array($first) && $first[1] === 'esc_html')
                    || (is_array($first) && $first[0] === T_CONSTANT_ENCAPSED_STRING && in_array($next, [')', ','], true));
                if (!$ok) $bad[] = $rel . ':' . (is_array($first) ? $first[2] : '?');
            }
        }
        $this->assertSame([], $bad, 'IB_Game_Exception thrown with an unescaped message');
    }
}
