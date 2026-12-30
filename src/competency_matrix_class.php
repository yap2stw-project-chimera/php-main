<?php
/**
 * CompetencyMatrix - Fully group-based template competency matrix management class
 *
 * Features:
 * - Competency groups with hierarchy
 * - Competencies assigned to groups
 * - Templates linked to groups, not individual competencies
 * - Template competencies linked with groups + expected levels
 * - User competency assessments
 * - Competency level examples
 * - Audit/versioning support (skeleton)
 */
class CompetencyMatrix {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    // ======= Groups =======
    public function createGroup($name, $description = null, $parentGroupId = null) {
        return $this->db->query(
            "INSERT INTO comp_matrix_groups (name, description, parent_group_id) VALUES (?, ?, ?)",
            $name, $description, $parentGroupId
        );
    }

    public function updateGroup($id, $name, $description) {
        return $this->db->query(
            "UPDATE comp_matrix_groups SET name = ?, description = ? WHERE id = ?",
            $name, $description, $id
        );
    }

    public function deleteGroup($id) {
        // Delete competencies under group
        $this->db->query("DELETE FROM comp_matrix_competencies WHERE group_id = ?", $id);
        // Delete template-group links
        $this->db->query("DELETE FROM comp_matrix_template_groups WHERE group_id = ?", $id);
        // Delete group itself
        return $this->db->query("DELETE FROM comp_matrix_groups WHERE id = ?", $id);
    }

    public function getGroups($parentGroupId = null) {
        if ($parentGroupId === null) {
            return $this->db->query("SELECT * FROM comp_matrix_groups WHERE parent_group_id IS NULL ORDER BY name")->fetchAll();
        }
        return $this->db->query("SELECT * FROM comp_matrix_groups WHERE parent_group_id = ? ORDER BY name", $parentGroupId)->fetchAll();
    }

    public function getGroup($id) {
        return $this->db->query("SELECT * FROM comp_matrix_groups WHERE id = ? LIMIT 1", $id)->fetchArray();
    }

    // ======= Competencies =======
    public function createCompetency($groupId, $name, $description = null, $isGroupCompetency = false) {
        return $this->db->query(
            "INSERT INTO comp_matrix_competencies (group_id, name, description, is_group_competency) VALUES (?, ?, ?, ?)",
            $groupId, $name, $description, (int)$isGroupCompetency
        );
    }

    public function updateCompetency($id, $name, $description, $isGroupCompetency = false) {
        return $this->db->query(
            "UPDATE comp_matrix_competencies SET name = ?, description = ?, is_group_competency = ? WHERE id = ?",
            $name, $description, (int)$isGroupCompetency, $id
        );
    }

    public function deleteCompetency($id) {
        $this->db->query("DELETE FROM comp_matrix_template_competencies WHERE competency_id = ?", $id);
        $this->db->query("DELETE FROM comp_matrix_competency_level_examples WHERE competency_id = ?", $id);
        $this->db->query("DELETE FROM comp_matrix_user_competencies WHERE competency_id = ?", $id);
        return $this->db->query("DELETE FROM comp_matrix_competencies WHERE id = ?", $id);
    }

    public function getCompetencies($groupId = null) {
        $sql = "SELECT c.*, g.name as group_name FROM comp_matrix_competencies c JOIN comp_matrix_groups g ON c.group_id = g.id";
        if ($groupId !== null) {
            $sql .= " WHERE c.group_id = ?";
            return $this->db->query($sql, $groupId)->fetchAll();
        }
        $sql .= " ORDER BY g.name, c.name";
        return $this->db->query($sql)->fetchAll();
    }

    public function getCompetency($id) {
        return $this->db->query(
            "SELECT c.*, g.name as group_name FROM comp_matrix_competencies c JOIN comp_matrix_groups g ON c.group_id = g.id WHERE c.id = ? LIMIT 1",
            $id
        )->fetchArray();
    }

    // ======= Templates =======
    public function createTemplate($name, $description = null) {
        return $this->db->query(
            "INSERT INTO comp_matrix_templates (name, description) VALUES (?, ?)",
            $name, $description
        );
    }

    public function updateTemplate($id, $name, $description) {
        return $this->db->query(
            "UPDATE comp_matrix_templates SET name = ?, description = ? WHERE id = ?",
            $name, $description, $id
        );
    }

    public function deleteTemplate($id) {
        $this->db->query("DELETE FROM comp_matrix_template_competencies WHERE template_id = ?", $id);
        $this->db->query("DELETE FROM comp_matrix_template_groups WHERE template_id = ?", $id);
        $this->db->query("DELETE FROM comp_matrix_user_competencies WHERE template_id = ?", $id);
        return $this->db->query("DELETE FROM comp_matrix_templates WHERE id = ?", $id);
    }

    public function getTemplates() {
        return $this->db->query("SELECT * FROM comp_matrix_templates ORDER BY name")->fetchAll();
    }

    public function getTemplate($id) {
        return $this->db->query("SELECT * FROM comp_matrix_templates WHERE id = ? LIMIT 1", $id)->fetchArray();
    }

    // ======= Template-Groups Association =======
    public function addGroupToTemplate($templateId, $groupId) {
        return $this->db->query(
            "INSERT INTO comp_matrix_template_groups (template_id, group_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE template_id = template_id",
            $templateId, $groupId
        );
    }

    public function clearTemplateGroups($templateId) {
        return $this->db->query(
            "DELETE FROM comp_matrix_template_groups WHERE template_id = ?",
            $templateId
        );
    }

    public function getTemplateGroups($templateId) {
        return $this->db->query(
            "SELECT tg.group_id, g.name, g.description FROM comp_matrix_template_groups tg JOIN comp_matrix_groups g ON tg.group_id = g.id WHERE tg.template_id = ?",
            $templateId
        )->fetchAll();
    }

    // ======= Template Competencies based on Template-Groups =======
    public function addCompetencyToTemplate($templateId, $groupId, $competencyId, $junior = 0, $medior = 0, $senior = 0) {
        return $this->db->query(
            "INSERT INTO comp_matrix_template_competencies
             (template_id, group_id, competency_id, expected_level_junior, expected_level_medior, expected_level_senior)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
             expected_level_junior = VALUES(expected_level_junior),
             expected_level_medior = VALUES(expected_level_medior),
             expected_level_senior = VALUES(expected_level_senior)",
            $templateId, $groupId, $competencyId, $junior, $medior, $senior
        );
    }

    public function getTemplateCompetencies($templateId) {
        return $this->db->query(
            "SELECT tc.*, c.name AS competency_name, g.name AS group_name
             FROM comp_matrix_template_competencies tc
             JOIN comp_matrix_competencies c ON tc.competency_id = c.id
             JOIN comp_matrix_groups g ON tc.group_id = g.id
             WHERE tc.template_id = ?
             ORDER BY g.name, c.name",
            $templateId
        )->fetchAll();
    }

    // ======= User Competencies =======
    public function setUserCompetency($userId, $competencyId, $actualLevel, $templateId = null, $assessorId = null, $notes = null) {
        return $this->db->query(
            "INSERT INTO comp_matrix_user_competencies
             (user_id, competency_id, actual_level, template_id, assessor_id, notes)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
             actual_level = VALUES(actual_level),
             template_id = VALUES(template_id),
             assessor_id = VALUES(assessor_id),
             notes = VALUES(notes),
             assessed_at = CURRENT_TIMESTAMP",
            $userId, $competencyId, $actualLevel, $templateId, $assessorId, $notes
        );
    }

    public function getUserCompetencies($userId) {
        return $this->db->query(
            "SELECT uc.*, c.name as competency_name, g.name as group_name, t.name as template_name,
             tc.expected_level_junior, tc.expected_level_medior, tc.expected_level_senior
             FROM comp_matrix_user_competencies uc
             JOIN comp_matrix_competencies c ON uc.competency_id = c.id
             JOIN comp_matrix_groups g ON c.group_id = g.id
             LEFT JOIN comp_matrix_templates t ON uc.template_id = t.id
             LEFT JOIN comp_matrix_template_competencies tc ON uc.competency_id = tc.competency_id AND (uc.template_id IS NULL OR uc.template_id = tc.template_id)
             WHERE uc.user_id = ?
             ORDER BY g.name, c.name",
            $userId
        )->fetchAll();
    }

    // ======= Competency Level Examples =======
    public function setCompetencyLevelExample($competencyId, $level, $exampleText) {
        if ($level < 1 || $level > 5) {
            throw new InvalidArgumentException('Level must be between 1 and 5');
        }
        return $this->db->query(
            "INSERT INTO comp_matrix_competency_level_examples (competency_id, level, example_text)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE example_text = VALUES(example_text)",
            $competencyId, $level, $exampleText
        );
    }

    public function getCompetencyLevelExample($competencyId, $level) {
        return $this->db->query(
            "SELECT example_text FROM comp_matrix_competency_level_examples WHERE competency_id = ? AND level = ? LIMIT 1",
            $competencyId, $level
        )->fetchColumn();
    }

    public function getAllLevelExamplesForCompetency($competencyId) {
        $rows = $this->db->query(
            "SELECT level, example_text FROM comp_matrix_competency_level_examples WHERE competency_id = ?",
            $competencyId
        )->fetchAll();
        $examples = [];
        for ($lvl = 1; $lvl <= 5; $lvl++) {
            $examples[$lvl] = null;
        }
        foreach ($rows as $row) {
            $examples[(int)$row['level']] = $row['example_text'];
        }
        return $examples;
    }

    // ======= Audit & Versioning ====
    private function logAudit($table, $entityId, $userId, $action, $oldValues = null, $newValues = null, $version = 1) {
        $this->db->query(
            "INSERT INTO comp_matrix_audit_log (table_name, entity_id, user_id, action, old_values, new_values, version)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            $table, $entityId, $userId, $action, json_encode($oldValues), json_encode($newValues), $version
        );
    }

    // Record an audit/exam for a competency for a user
    public function setCompetencyAudit($userId, $competencyId, $takenByUserId, $auditText, $planToImprove, $auditDate = null) {
        if ($auditDate === null) {
            $auditDate = date('Y-m-d H:i:s');
        }
        // Insert or update audit record
        return $this->db->query(
            "INSERT INTO compmatrixcompetencyaudits 
            (userid, competencyid, taken_by_userid, audit_text, plan_to_improve, audit_date) 
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
              taken_by_userid = VALUES(taken_by_userid),
              audit_text = VALUES(audit_text),
              plan_to_improve = VALUES(plan_to_improve),
              audit_date = VALUES(audit_date)",
            [$userId, $competencyId, $takenByUserId, $auditText, $planToImprove, $auditDate]
        );
    }

    // Get audit details for a user's competency
    public function getCompetencyAudit($userId, $competencyId) {
        return $this->db->query(
            "SELECT * FROM compmatrixcompetencyaudits WHERE userid = ? AND competencyid = ? LIMIT 1",
            [$userId, $competencyId]
        )->fetchArray();
    }

    // Update plan to improve for an existing competency audit
    public function updateImprovementPlan($userId, $competencyId, $newPlan) {
        return $this->db->query(
            "UPDATE compmatrixcompetencyaudits SET plan_to_improve = ? WHERE userid = ? AND competencyid = ?",
            [$newPlan, $userId, $competencyId]
        );
    }

}

?>

