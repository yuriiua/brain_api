<?php
/*
 * @ https://EasyToYou.eu - IonCube v11 Decoder Online
 * @ PHP 7.2 & 7.3
 * @ Decoder version: 1.1.6
 * @ Release: 10/08/2022
 */

// Decoded file for php version 72.
require_once "soforp_view.php";
class NeoSeoWidgets extends SoforpWidgets
{
    private $allowed_options;
    public function __construct($nameSpace, $params)
    {
        parent::__construct($nameSpace, $params);
        $this->allowed_options = isset($params["allowed_options"]) ? $params["allowed_options"] : [];
    }
    public function dropdown($property, $options, $params = [])
    {

        return parent::dropdown($property, $options, $params);
    }
    public function dropdownLite($property, $options, $keys = [])
    {

        return parent::dropdownLite($property, $options, $keys);
    }
    public function dropdownLiteTemplate($property, $options, $keys = [])
    {

        return parent::dropdownLiteTemplate($property, $options, $keys);
    }
    public function dropdownB($property, $array, $options)
    {

        return parent::dropdownB($property, $options, $options);
    }
    public function dropdownMultiStore($stores, $property, $options)
    {

        return parent::dropdownMultiStore($stores, $property, $options);
    }
    public function dropdownA($property, $array, $index, $options)
    {

        return parent::dropdownA($property, $array, $index, $options);
    }
    public function input($property)
    {

        return parent::input($property);
    }
    public function inputRequired($property, $required = false, $error = "")
    {

        return parent::inputRequired($property, $required, $error);
    }
    public function dateInput($property, $required = false, $error = "")
    {

        return parent::dateInput($property, $required, $error);
    }
    public function inputLite($property, $keys = [])
    {

        return parent::inputLite($property, $keys);
    }
    public function inputMultiStore($stores, $property)
    {

        return parent::inputMultiStore($stores, $property);
    }
    public function inputColor($property)
    {

        return parent::inputColor($property);
    }
    public function inputGradientColor($property)
    {

        return parent::inputGradientColor($property);
    }
    public function inputImage($property, $placeholder, $img)
    {

        return parent::inputImage($property, $placeholder, $img);
    }
    public function inputA($property, $array, $index)
    {

        return parent::inputA($property, $array, $index);
    }
    public function localeInput($property, $languages)
    {

        return parent::localeInput($property, $languages);
    }
    public function localeInputRequired($property, $languages, $required = false, $error = "")
    {

        return parent::localeInputRequired($property, $languages, $required, $error);
    }
    public function localeInputLite($property, $languages, $keys = [])
    {

        return parent::localeInputLite($property, $languages, $keys);
    }
    public function localeInputMultiStore($stores, $property, $languages)
    {

        return parent::localeInputMultiStore($stores, $property, $languages);
    }
    public function localeTextarea($property, $languages)
    {

        return parent::localeTextarea($property, $languages);
    }
    public function password($property)
    {

        return parent::password($property);
    }
    public function textarea($property, $rows = 6)
    {

        return parent::textarea($property, $rows = 6);
    }
    public function textareaMultiStore($stores, $property, $rows = 6, $style = "")
    {

        return parent::textareaMultiStore($stores, $property, $rows = 6, $style = "");
    }
    public function textareaWideMultiStore($stores, $property, $rows = 6, $style = "")
    {

        return parent::textareaWideMultiStore($stores, $property, $rows = 6, $style = "");
    }
    public function textareaA($property, $array, $index, $rows = 6)
    {

        return parent::textareaA($property, $array, $index, $rows = 6);
    }
    public function localeTextareaA($property, $array, $index, $languages, $rows = 6)
    {

        return parent::localeTextareaA($property, $array, $index, $languages, $rows = 6);
    }
    public function text($property)
    {
        return parent::text($property);
    }
    public function textA($property, $array, $index)
    {

        return parent::textA($property, $array, $index);
    }
    public function checklist($property, $options)
    {

        return parent::checklist($property, $options);
    }
    public function checklistA($property, $array, $index, $options)
    {

        return parent::checklistA($property, $array, $index, $options);
    }
    public function checklistMultiStore($stores, $property, $options)
    {

        return parent::checklistMultiStore($stores, $property, $options);
    }
    public function checkbox($property)
    {

        return parent::checkbox($property);
    }
    public function inputMultiStoreImageSize($stores, $property, $options)
    {

        return parent::inputMultiStoreImageSize($stores, $property, $options);
    }
    public function watermarkMultiStore($stores)
    {
        if (isset($this->params["widget_hash"]) && $this->nameSpace != "" && is_array($this->allowed_options) && !in_array("neoseo_watermark_image", $this->allowed_options)) {
            return $this->_obfuscated_FF9AC099BCA49AB8B1BC889882879CBAC08CA4B6B68C81_("neoseo_watermark_image");
        }
        return parent::watermarkMultiStore($stores);
    }
    public function newWidgets($widget, $property, $options = [])
    {
        return parent::newWidgets($widget, $property, $options);
    }
    public function licenseField()
    {
            $widgets_hash = $this->params["widget_hash"];
            $widgets_hash = substr($widgets_hash, -5) . substr($widgets_hash, 0, -5);
            $widgets_hash = base64_decode($widgets_hash);
            $widget_data = @json_decode($widgets_hash, true);
            echo "<div class=\"alert alert-success\">\n                 <i class=\"fa fa-exclamation-circle\"></i> " . $this->params["text_valid_to"] . " " . $widget_data["valid_to"] . "\n                 \t<button type=\"button\" class=\"close\" data-dismiss=\"alert\">&times;</button>\n              </div>\n\t\t";
            echo "<div class=\"alert alert-success\">\n                 <i class=\"fa fa-exclamation-circle\"></i>" . $this->params["text_est_time"] . " " . $widget_data["est_days"] . "\n                     <button type=\"button\" class=\"close\" data-dismiss=\"alert\">&times;</button>\n                 </div>";
            echo "<div class=\"alert alert-success\">\n                 <i class=\"fa fa-check-circle\"></i>\n                    " . $this->params["text_mode"] . " " . $this->params["text_mode_" . $widget_data["work_mode"]] . "\n                  <button type=\"button\" class=\"close\" data-dismiss=\"alert\">&times;</button>\n               </div>";
        
        $this->textarea("module_key");
    }
    private function _obfuscated_FF9AC099BCA49AB8B1BC889882879CBAC08CA4B6B68C81_($property)
    {
        echo "        <div class=\"form-group\" id=\"field_";
        echo $property;
        echo "\" style=\"display: inline-block; width: 100%;\">\n            <div class=\"col-sm-5\">\n                <label class=\"control-label\"\n                       for=\"";
        echo $this->nameSpace . $property;
        echo "\">";
        echo $this->params["entry_" . $property];
        echo "</label>\n                <br>\n\t\t\t\t";
        if (isset($this->params["entry_" . $property . "_desc"])) {
            echo $this->params["entry_" . $property . "_desc"];
        }
        echo "            </div>\n            <div class=\"col-sm-7\"><div class=\"alert alert-danger\">\n                    <i class=\"fa fa-exclamation-circle\"></i> ";
        echo $this->params["text_not_included_in_license"];
        echo "                    <button type=\"button\" class=\"close\" data-dismiss=\"alert\">&times;</button>\n                </div>\n            </div>\n        </div>\n\t\t";
    }
}

?>