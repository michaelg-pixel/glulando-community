        $messages = array_reverse(array_map(function($r) use ($reactions) {
            $content = $r->content;
            // Strip ##ACTIONS## fuer sauberes Frontend-Rendering (persist.js)
            if ($r->role === 'assistant') {
                $content = preg_replace('/\s*##ACTIONS##.*?##ACTIONS##/s', '', $content);
                $content = trim($content);
            }
            return ['id'=>(int)$r->id,'role'=>$r->role,'content'=>$content,'time'=>$r->created_at,'reactions'=>$reactions[(int)$r->id]??[]];
        }, $rows));