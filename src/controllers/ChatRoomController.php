        if ($type === 'group') {
            $name = trim($in['name'] ?? '');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                Response::error('Gruppenname muss 2-100 Zeichen haben.', 422); return;
            }
            $bal = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$u->sub, $wid]);
            if (((int) ($bal->balance ?? 0)) < self::GROUP_COST) {
                Response::error('Nicht genug Credits ('. self::GROUP_COST .' benoetigt).', 422); return;
            }
            $emoji = mb_substr($in['emoji'] ?? '', 0, 10) ?: null;
            $maxM = min(max((int) ($in['max_members'] ?? 20), 3), self::MAX_GROUP);
            $roomId = $this->db->insert(
                "INSERT INTO chat_rooms (webapp_id, type, name, avatar_emoji, created_by, max_members) VALUES (?,?,?,?,?,?)",
                [$wid, 'group', $name, $emoji, $u->sub, $maxM]
            );
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'owner')", [$roomId, $u->sub]);
            $this->db->insert("INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')", [$roomId, $u->sub, 'Gruppe erstellt']);
            $this->db->execute("UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ?", [self::GROUP_COST, self::GROUP_COST, $u->sub, $wid]);
            $this->db->insert("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, action_type, description, created_at) VALUES (?,?,?,'debit','chat_room_create','Gruppenraum erstellt',NOW())", [$u->sub, $wid, self::GROUP_COST]);
            $memberIds = $in['member_ids'] ?? [];
            $this->inviteMembers($roomId, $wid, $u->sub, $memberIds);
            Response::success(['room_id' => $roomId], 'Gruppe erstellt.', 201);
        } else {
            Response::error('Nutze POST /chat-rooms/dm/{userId} fuer DMs.', 422);
        }